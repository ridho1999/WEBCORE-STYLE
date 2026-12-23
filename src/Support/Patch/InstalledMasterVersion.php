<?php

namespace CoreBank\Master\Support\Patch;

use Composer\InstalledVersions;

final class InstalledMasterVersion
{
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
    public static function current(): string
    {
        $pretty = InstalledVersions::getPrettyVersion('core-bank/master')
            ?? InstalledVersions::getVersion('core-bank/master');

        return ltrim($pretty, 'vV');
    }
}
