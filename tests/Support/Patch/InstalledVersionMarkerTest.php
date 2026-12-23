<?php

namespace CoreBank\Master\Tests\Support\Patch;

use CoreBank\Master\Support\Backup\ProcessRunnerContract;
use CoreBank\Master\Support\Patch\InstalledMasterVersion;
use CoreBank\Master\Tests\Support\Backup\FakeDatabaseRunner;
use CoreBank\Master\Tests\TestCase;
use Illuminate\Support\Facades\File;
use ZipArchive;

/**
 * The version recorded by a patch describes the code in install_path, so it
 * must not outlive that code. `master.patch.version_file` is deliberately NOT
 * set here: its default is what is being tested.
 */
class InstalledVersionMarkerTest extends TestCase
{
    private string $root;

    private string $installPath;

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $this->root = sys_get_temp_dir().'/installed-version-marker-'.uniqid('', true);
        $this->installPath = $this->root.'/vendor/core-bank/master';

        $app['config']->set('master.patch.install_path', $this->installPath);
        $app['config']->set('master.backup.path', $this->root.'/backups');
        $app['config']->set('database.connections.tenant', ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']);
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->instance(ProcessRunnerContract::class, new FakeDatabaseRunner());
        $this->installPackage('original code');
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->root);

        parent::tearDown();
    }

    /** What Composer does on an install or update: the package directory is replaced as a whole. */
    private function installPackage(string $code): void
    {
        File::deleteDirectory($this->installPath);
        File::ensureDirectoryExists($this->installPath.'/src');
        file_put_contents($this->installPath.'/src/Foo.php', $code);
    }

    private function composerVersion(): string
    {
        return ltrim(\Composer\InstalledVersions::getPrettyVersion('core-bank/master') ?? '', 'vV');
    }

    private function patchZip(string $fromVersion, string $toVersion, string $fromCode, string $toCode): string
    {
        $path = $this->root.'/'.uniqid('patch-').'.zip';

        $zip = new ZipArchive();
        $zip->open($path, ZipArchive::CREATE);
        $zip->addFromString('manifest.json', json_encode([
            'patch_type' => 'master',
            'from_version' => $fromVersion,
            'to_version' => $toVersion,
            'changelog' => '',
            'created_at' => '2026-12-23T00:00:00+00:00',
            'changed_files' => [['path' => 'src/Foo.php', 'from_sha256' => hash('sha256', $fromCode), 'to_sha256' => hash('sha256', $toCode)]],
            'added_files' => [],
            'removed_files' => [],
            'new_migrations' => [],
        ]));
        $zip->addFromString('files/src/Foo.php', $toCode);
        $zip->close();

        return $path;
    }

    public function test_the_version_is_recorded_inside_install_path_by_default(): void
    {
        $this->assertSame($this->installPath.'/.installed-version', config('master.patch.version_file'));

        $this->artisan('master:patch-apply', ['path' => $this->patchZip($this->composerVersion(), '99.0.0', 'original code', 'patched code')])
            ->assertExitCode(0);

        $this->assertSame('99.0.0', file_get_contents($this->installPath.'/.installed-version'));
        $this->assertSame('99.0.0', InstalledMasterVersion::current());
    }

    public function test_the_standalone_default_matches_the_one_the_provider_fills_in(): void
    {
        $filledIn = config('master.patch.version_file');
        file_put_contents($filledIn, '1.2.3');
        config(['master.patch.version_file' => null]);

        $this->assertSame('1.2.3', InstalledMasterVersion::current());
    }

    /**
     * An older recorded version, then a full install of a newer package: the
     * gate must follow the newly installed code, in both directions.
     */
    public function test_a_full_reinstall_of_a_newer_version_replaces_an_older_recorded_version(): void
    {
        file_put_contents(config('master.patch.version_file'), '0.4.0');
        $this->assertSame('0.4.0', InstalledMasterVersion::current());

        $this->installPackage('newer code');

        $this->assertTrue(version_compare($this->composerVersion(), '0.4.0', '>'));
        $this->assertSame($this->composerVersion(), InstalledMasterVersion::current());

        // The patch for the version that used to be installed is refused...
        $this->artisan('master:patch-apply', ['path' => $this->patchZip('0.4.0', '0.5.0', 'patched code', 'stale code')])
            ->expectsOutputToContain('does NOT match')
            ->assertExitCode(1);
        $this->assertSame('newer code', file_get_contents($this->installPath.'/src/Foo.php'));

        // ...and the one for the version that IS installed is accepted.
        $this->artisan('master:patch-apply', ['path' => $this->patchZip($this->composerVersion(), '99.0.0', 'newer code', 'newest code')])
            ->assertExitCode(0);
        $this->assertSame('newest code', file_get_contents($this->installPath.'/src/Foo.php'));
    }

    /** `vendor/` rebuilt from composer.lock: the code goes back, so the recorded version must too. */
    public function test_a_vendor_rebuild_that_reverts_a_patch_also_reverts_the_recorded_version(): void
    {
        $this->artisan('master:patch-apply', ['path' => $this->patchZip($this->composerVersion(), '99.0.0', 'original code', 'patched code')])
            ->assertExitCode(0);
        $this->assertSame('99.0.0', InstalledMasterVersion::current());

        $this->installPackage('original code');

        $this->assertSame($this->composerVersion(), InstalledMasterVersion::current());

        $this->artisan('master:patch-apply', ['path' => $this->patchZip('99.0.0', '99.1.0', 'patched code', 'next code')])
            ->expectsOutputToContain('does NOT match')
            ->assertExitCode(1);
        $this->assertSame('original code', file_get_contents($this->installPath.'/src/Foo.php'));
    }
}
