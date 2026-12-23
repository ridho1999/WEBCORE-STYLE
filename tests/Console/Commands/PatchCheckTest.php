<?php

namespace CoreBank\Master\Tests\Console\Commands;

use CoreBank\Master\Tests\TestCase;
use ZipArchive;

class PatchCheckTest extends TestCase
{
    private function makePatchZip(
        string $fromVersion,
        string $toVersion,
        array $changedFiles = [],
        array $extraPayloadFiles = [],
        array $newMigrations = [],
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
            'new_migrations' => $newMigrations,
        ];

        $zip->addFromString('manifest.json', json_encode($manifest));

        foreach ($extraPayloadFiles as $filePath => $contents) {
            $zip->addFromString('files/'.$filePath, $contents);
        }

        $zip->close();

        return $path;
    }

    public function test_patch_check_exits_zero_and_prints_safe_to_apply_report(): void
    {
        $installed = ltrim(\Composer\InstalledVersions::getPrettyVersion('core-bank/master') ?? '', 'vV');
        $zip = $this->makePatchZip(
            fromVersion: $installed,
            toVersion: '99.0.0',
            newMigrations: ['2026_12_23_000000_add_widgets_table.php'],
        );

        $this->artisan('master:patch-check', ['path' => $zip])
            ->assertExitCode(0)
            ->expectsOutputToContain('99.0.0')
            ->expectsOutputToContain('would run: 2026_12_23_000000_add_widgets_table.php');
    }

    public function test_patch_check_exits_nonzero_on_version_mismatch_and_writes_nothing(): void
    {
        $zip = $this->makePatchZip(fromVersion: '0.0.1-definitely-not-installed', toVersion: '99.0.0');
        $lockPath = rtrim(config('master.backup.path'), DIRECTORY_SEPARATOR).'/.lock';

        $this->artisan('master:patch-check', ['path' => $zip])->assertExitCode(1);

        $this->assertFileDoesNotExist($lockPath);
    }

    public function test_patch_check_exits_nonzero_and_reports_forbidden_files(): void
    {
        $installed = ltrim(\Composer\InstalledVersions::getPrettyVersion('core-bank/master') ?? '', 'vV');
        $zip = $this->makePatchZip(
            fromVersion: $installed,
            toVersion: '99.0.0',
            extraPayloadFiles: ['.env' => 'SECRET=1'],
        );

        $this->artisan('master:patch-check', ['path' => $zip])
            ->assertExitCode(1)
            ->expectsOutputToContain('.env');
    }

    public function test_patch_check_never_creates_a_backup_directory(): void
    {
        $backupPath = sys_get_temp_dir().'/patch-check-backup-test-'.uniqid();
        config(['master.backup.path' => $backupPath]);

        $installed = ltrim(\Composer\InstalledVersions::getPrettyVersion('core-bank/master') ?? '', 'vV');
        $zip = $this->makePatchZip(fromVersion: $installed, toVersion: '99.0.0');

        $this->artisan('master:patch-check', ['path' => $zip])->assertExitCode(0);

        $this->assertDirectoryDoesNotExist($backupPath);
    }
}
