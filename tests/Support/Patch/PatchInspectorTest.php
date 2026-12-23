<?php

namespace CoreBank\Master\Tests\Support\Patch;

use CoreBank\Master\Support\Patch\PatchInspector;
use CoreBank\Master\Tests\TestCase;
use ZipArchive;

class PatchInspectorTest extends TestCase
{
    private function makePatchZip(
        string $fromVersion,
        string $toVersion,
        array $changedFiles = [],
        array $extraPayloadFiles = [],
        array $migrationPayloadFiles = [],
    ): string {
        $path = sys_get_temp_dir().'/patch-test-'.uniqid().'.zip';

        $zip = new ZipArchive();
        $zip->open($path, ZipArchive::CREATE);

        $manifest = [
            'patch_type' => 'incremental',
            'from_version' => $fromVersion,
            'to_version' => $toVersion,
            'changelog' => 'Test changelog entry.',
            'created_at' => '2026-12-23T00:00:00+00:00',
            'changed_files' => $changedFiles,
            'added_files' => [],
            'removed_files' => [],
            'new_migrations' => array_keys($migrationPayloadFiles),
        ];

        $zip->addFromString('manifest.json', json_encode($manifest));

        foreach ($extraPayloadFiles as $filePath => $contents) {
            $zip->addFromString('files/'.$filePath, $contents);
        }

        foreach ($migrationPayloadFiles as $filePath => $contents) {
            $zip->addFromString('migrations/'.$filePath, $contents);
        }

        $zip->close();

        return $path;
    }

    public function test_inspect_reports_version_match_when_installed_version_equals_from_version(): void
    {
        // Testbench's own composer.lock/installed.json in this sandbox has
        // core-bank/master installed at some known version — read it via
        // InstalledVersions::getPrettyVersion('core-bank/master') in the test
        // itself to build a manifest whose from_version matches it exactly,
        // rather than hardcoding an assumed version string.
        $installed = ltrim(\Composer\InstalledVersions::getPrettyVersion('core-bank/master') ?? '', 'vV');
        $zip = $this->makePatchZip(fromVersion: $installed, toVersion: '99.0.0');

        $report = (new PatchInspector())->inspect($zip);

        $this->assertTrue($report->versionMatches);
        $this->assertTrue($report->safeToApply);
    }

    public function test_inspect_falls_back_to_get_version_when_pretty_version_is_null(): void
    {
        // No package actually installed in this sandbox has pretty_version
        // === null with a non-null version (checked via
        // InstalledVersions::getAllRawData()): every genuinely-installed
        // package carries a pretty_version, and the only entries missing one
        // are "replaced" virtual packages, for which getVersion() is also
        // null. So we force the exact condition the fallback guards against
        // by reaching into Composer\InstalledVersions' private per-vendor-dir
        // cache via reflection — the same data getInstalled() reads from —
        // and restore it in finally so no other test observes the change.
        $state = $this->forcePrettyVersionNullForCoreBankMaster();

        try {
            $this->assertNull(\Composer\InstalledVersions::getPrettyVersion('core-bank/master'));

            $expectedFallback = ltrim(\Composer\InstalledVersions::getVersion('core-bank/master'), 'vV');
            $zip = $this->makePatchZip(fromVersion: $expectedFallback, toVersion: '99.0.0');

            $report = (new PatchInspector())->inspect($zip);

            $this->assertTrue($report->versionMatches);
            $this->assertTrue($report->safeToApply);
        } finally {
            $this->restoreInstalledVersionsCache($state);
        }
    }

    /**
     * @return array{0: \ReflectionProperty, 1: string, 2: array}
     */
    private function forcePrettyVersionNullForCoreBankMaster(): array
    {
        $property = new \ReflectionProperty(\Composer\InstalledVersions::class, 'installedByVendor');
        $property->setAccessible(true);

        // Populate the lazily-built per-vendor-dir cache before mutating it.
        \Composer\InstalledVersions::getPrettyVersion('core-bank/master');

        $cache = $property->getValue();
        $vendorDir = array_key_first($cache);
        $original = $cache[$vendorDir];

        $forced = $original;
        $forced['versions']['core-bank/master']['pretty_version'] = null;
        $cache[$vendorDir] = $forced;
        $property->setValue(null, $cache);

        return [$property, $vendorDir, $original];
    }

    private function restoreInstalledVersionsCache(array $state): void
    {
        [$property, $vendorDir, $original] = $state;
        $cache = $property->getValue();
        $cache[$vendorDir] = $original;
        $property->setValue(null, $cache);
    }

    public function test_inspect_reports_version_mismatch(): void
    {
        $zip = $this->makePatchZip(fromVersion: '0.0.1-definitely-not-installed', toVersion: '99.0.0');

        $report = (new PatchInspector())->inspect($zip);

        $this->assertFalse($report->versionMatches);
        $this->assertFalse($report->safeToApply);
    }

    public function test_inspect_flags_forbidden_dot_env_in_payload_regardless_of_version_match(): void
    {
        $installed = ltrim(\Composer\InstalledVersions::getPrettyVersion('core-bank/master') ?? '', 'vV');
        $zip = $this->makePatchZip(fromVersion: $installed, toVersion: '99.0.0', extraPayloadFiles: ['.env' => 'SECRET=1']);

        $report = (new PatchInspector())->inspect($zip);

        $this->assertContains('.env', $report->forbiddenFiles);
        $this->assertFalse($report->safeToApply);
    }

    public function test_inspect_flags_forbidden_key_and_pem_files_in_payload(): void
    {
        $installed = ltrim(\Composer\InstalledVersions::getPrettyVersion('core-bank/master') ?? '', 'vV');
        $zip = $this->makePatchZip(fromVersion: $installed, toVersion: '99.0.0', extraPayloadFiles: [
            'config/app.key' => 'secret-key',
            'certs/server.pem' => 'secret-pem',
            'src/Services/Foo.php' => '<?php // fine',
        ]);

        $report = (new PatchInspector())->inspect($zip);

        $this->assertContains('config/app.key', $report->forbiddenFiles);
        $this->assertContains('certs/server.pem', $report->forbiddenFiles);
        $this->assertNotContains('src/Services/Foo.php', $report->forbiddenFiles);
        $this->assertFalse($report->safeToApply);
    }

    /**
     * I3(b): a forbidden filename smuggled in via migrations/ (not just
     * files/) must be caught too — a `.pem` dropped alongside a migration's
     * filename is just as much a secret leak as one under files/.
     */
    public function test_inspect_flags_forbidden_files_smuggled_in_via_migrations_payload(): void
    {
        $installed = ltrim(\Composer\InstalledVersions::getPrettyVersion('core-bank/master') ?? '', 'vV');
        $zip = $this->makePatchZip(fromVersion: $installed, toVersion: '99.0.0', migrationPayloadFiles: [
            'server.pem' => 'secret-key-material',
            '2026_12_23_000000_add_widgets_table.php' => '<?php // fine',
        ]);

        $report = (new PatchInspector())->inspect($zip);

        $this->assertContains('server.pem', $report->forbiddenFiles);
        $this->assertNotContains('2026_12_23_000000_add_widgets_table.php', $report->forbiddenFiles);
        $this->assertFalse($report->safeToApply);
    }

    public function test_inspect_reports_drift_without_blocking_apply(): void
    {
        // Point the inspector's install path at this very repo checkout (which
        // the scratch-copy test run is executing from), so a real, currently
        // installed file is available to hash — without depending on
        // vendor/core-bank/master existing (it doesn't: this package is the
        // root package under test, not an installed dependency, in this
        // sandbox).
        config(['master.patch.install_path' => dirname(__DIR__, 3)]);

        $installed = ltrim(\Composer\InstalledVersions::getPrettyVersion('core-bank/master') ?? '', 'vV');
        $zip = $this->makePatchZip(
            fromVersion: $installed,
            toVersion: '99.0.0',
            changedFiles: [['path' => 'src/Services/MenuPermissionService.php', 'from_sha256' => 'not-the-real-hash', 'to_sha256' => 'irrelevant-here']],
        );

        $report = (new PatchInspector())->inspect($zip);

        $this->assertNotEmpty($report->driftWarnings);
        $this->assertTrue($report->safeToApply);
    }

    public function test_inspect_reports_drift_when_changed_file_is_missing_entirely(): void
    {
        config(['master.patch.install_path' => dirname(__DIR__, 3)]);

        $installed = ltrim(\Composer\InstalledVersions::getPrettyVersion('core-bank/master') ?? '', 'vV');
        $zip = $this->makePatchZip(
            fromVersion: $installed,
            toVersion: '99.0.0',
            changedFiles: [['path' => 'src/Services/DoesNotExist.php', 'from_sha256' => 'irrelevant', 'to_sha256' => 'irrelevant']],
        );

        $report = (new PatchInspector())->inspect($zip);

        $this->assertNotEmpty($report->driftWarnings);
        $this->assertStringContainsString('src/Services/DoesNotExist.php', $report->driftWarnings[0]);
        $this->assertTrue($report->safeToApply);
    }
}
