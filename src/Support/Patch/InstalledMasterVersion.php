<?php

namespace CoreBank\Master\Support\Patch;

use Composer\InstalledVersions;

final class InstalledMasterVersion
{
    /**
     * A successful `master:patch-apply` writes its manifest's `to_version` as
     * the PLAIN STRING contents of `config('master.patch.version_file')`.
     * Composer's own install metadata does not know about patches and would
     * keep reporting the pre-patch version, so while that file exists it is
     * the more accurate source.
     *
     * It is only accurate about the code it was written for. A full package
     * install or a rebuilt vendor/ replaces that code, which is why the file
     * lives inside install_path by default: it is then removed along with
     * the patched code, and Composer's version applies again.
     *
     * The inline defaults (rather than relying on
     * MasterServiceProvider::boot() having filled them in) let this class
     * work standalone, without the provider's boot() having run first.
     */
    public static function current(): string
    {
        $versionFile = config('master.patch.version_file')
            ?? self::defaultVersionFile(config('master.patch.install_path') ?? base_path('vendor/core-bank/master'));

        if (is_file($versionFile)) {
            $recorded = trim((string) file_get_contents($versionFile));

            if ($recorded !== '') {
                return $recorded;
            }
        }

        return self::fromComposer();
    }

    public static function defaultVersionFile(string $installPath): string
    {
        return rtrim($installPath, DIRECTORY_SEPARATOR).'/.installed-version';
    }

    /**
     * `InstalledVersions::getVersion()` returns the normalized, 4-segment
     * version (e.g. "1.1.0.0"); `getPrettyVersion()` returns the original,
     * human-written version string (e.g. "v1.1.0" or "1.1.0"), falling back
     * to the normalized version when no pretty version was recorded (e.g. an
     * install resolved from a branch/VCS checkout rather than an explicit
     * tag). The `ltrim(..., 'vV')` matches Composer's own "v" stripping for
     * standard Composer version normalization (e.g. "v1.1.0" -> "1.1.0").
     *
     * Kept identical to PackageBuilderService::installedMasterVersion() in
     * the portal-provisioning repo so the two never drift apart.
     */
    private static function fromComposer(): string
    {
        $pretty = InstalledVersions::getPrettyVersion('core-bank/master')
            ?? InstalledVersions::getVersion('core-bank/master');

        return ltrim($pretty, 'vV');
    }
}
