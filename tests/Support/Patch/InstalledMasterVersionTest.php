<?php

namespace CoreBank\Master\Tests\Support\Patch;

use CoreBank\Master\Support\Patch\InstalledMasterVersion;
use CoreBank\Master\Tests\TestCase;

class InstalledMasterVersionTest extends TestCase
{
    /**
     * I1: once a version-tracking file exists, it is consulted FIRST and
     * entirely replaces the Composer-based lookup — this is what makes the
     * installed version actually move forward after a successful
     * master:patch-apply, since Composer's own install metadata never
     * changes again after the original `composer install`.
     */
    public function test_current_returns_the_version_file_contents_when_it_exists(): void
    {
        $versionFile = sys_get_temp_dir().'/installed-master-version-test-'.uniqid().'.json';
        file_put_contents($versionFile, '2.5.0');
        config(['master.patch.version_file' => $versionFile]);

        $this->assertSame('2.5.0', InstalledMasterVersion::current());
    }

    public function test_current_trims_whitespace_from_the_version_file_contents(): void
    {
        $versionFile = sys_get_temp_dir().'/installed-master-version-test-'.uniqid().'.json';
        file_put_contents($versionFile, "2.5.0\n");
        config(['master.patch.version_file' => $versionFile]);

        $this->assertSame('2.5.0', InstalledMasterVersion::current());
    }

    public function test_current_falls_back_to_composer_when_the_version_file_does_not_exist(): void
    {
        config(['master.patch.version_file' => sys_get_temp_dir().'/installed-master-version-test-'.uniqid().'-missing.json']);

        $expected = ltrim(\Composer\InstalledVersions::getPrettyVersion('core-bank/master') ?? '', 'vV');

        $this->assertSame($expected, InstalledMasterVersion::current());
    }

    public function test_current_falls_back_to_composer_when_the_version_file_is_empty(): void
    {
        $versionFile = sys_get_temp_dir().'/installed-master-version-test-'.uniqid().'.json';
        file_put_contents($versionFile, '');
        config(['master.patch.version_file' => $versionFile]);

        $expected = ltrim(\Composer\InstalledVersions::getPrettyVersion('core-bank/master') ?? '', 'vV');

        $this->assertSame($expected, InstalledMasterVersion::current());
    }
}
