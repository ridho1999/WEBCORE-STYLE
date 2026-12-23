<?php

namespace CoreBank\Master\Support\Patch;

use Composer\InstalledVersions;

final class InstalledMasterVersion
{
    /**
     * A successful `master:patch-apply` writes its manifest's `to_version` as
     * the PLAIN STRING contents of `config('master.patch.version_file')` —
     * patch-apply is the only mechanism in this whole design that ever
     * changes MASTER's code post-install, so once that file exists, it is a
     * more accurate source of truth than Composer's own install metadata
     * (which never changes again after the original `composer install`, and
     * so would otherwise report the pre-patch version forever). The inline
     * config() default (rather than relying on MasterServiceProvider::boot()
     * having filled it in) matches the same reasoning as the
     * 'master.patch.install_path' default above: this class must work
     * standalone/unit-tested without the provider's boot() necessarily
     * having run first.
     */
    public static function current(): string
    {
        $versionFile = config('master.patch.version_file', storage_path('app/master-installed-version.json'));

        if (is_file($versionFile)) {
            $recorded = trim((string) file_get_contents($versionFile));

            if ($recorded !== '') {
                return $recorded;
            }
        }

        return self::fromComposer();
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
