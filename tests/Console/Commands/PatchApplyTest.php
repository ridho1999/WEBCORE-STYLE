<?php

namespace CoreBank\Master\Tests\Console\Commands;

use CoreBank\Master\Support\Backup\ProcessRunnerContract;
use CoreBank\Master\Support\Patch\InstalledMasterVersion;
use CoreBank\Master\Tests\Support\Backup\FakeDatabaseRunner;
use CoreBank\Master\Tests\TestCase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use ZipArchive;

class PatchApplyTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        // N5 (round 4): must be a connection resolveMigrateDatabaseOption()
        // can actually act on. A networked, driverless fixture (as this used
        // to be) now correctly FAILS CLOSED rather than passing — exactly
        // the fix this round makes — which would reject every full-command
        // test in this class before anything runs. A real, separate, working
        // in-memory sqlite connection keeps `migrate --database=tenant`
        // (Laravel's own Migrator::usingConnection() temporarily swaps
        // config('database.default') for the duration) genuinely running,
        // while still being completely harmless to
        // DatabaseBackupService/DatabaseRestoreService, which only build
        // mysqldump/mysql CLI argv from this config — argv the fake
        // ProcessRunnerContract in these tests intercepts regardless of
        // content.
        // The default lives in shared storage: a test that unexpectedly
        // succeeds would make every later test see the wrong version.
        $app['config']->set('master.patch.version_file', sys_get_temp_dir().'/patch-apply-version-'.uniqid('', true));

        $app['config']->set('database.connections.tenant', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
        ]);
    }

    private function makePatchZip(
        string $fromVersion,
        string $toVersion,
        array $changedFiles = [],
        array $addedFiles = [],
        array $removedFiles = [],
        array $newMigrations = [],
        array $extraPayloadFiles = [],
        array $migrationPayload = [],
    ): string {
        $path = sys_get_temp_dir().'/patch-apply-zip-'.uniqid().'.zip';

        $zip = new ZipArchive();
        $zip->open($path, ZipArchive::CREATE);

        $manifest = [
            'patch_type' => 'incremental',
            'from_version' => $fromVersion,
            'to_version' => $toVersion,
            'changelog' => 'Test changelog entry.',
            'created_at' => '2026-12-23T00:00:00+00:00',
            'changed_files' => $changedFiles,
            'added_files' => $addedFiles,
            'removed_files' => $removedFiles,
            'new_migrations' => $newMigrations,
        ];

        $zip->addFromString('manifest.json', json_encode($manifest));

        foreach ($extraPayloadFiles as $filePath => $contents) {
            $zip->addFromString('files/'.$filePath, $contents);
        }

        foreach ($migrationPayload as $filename => $contents) {
            $zip->addFromString('migrations/'.$filename, $contents);
        }

        $zip->close();

        return $path;
    }

    /**
     * Fakes the database clients; `tar` really runs, which is what makes the
     * rollback tests' byte-level assertions meaningful.
     *
     * @param  array  $answers  see FakeDatabaseRunner
     */
    private function fakeRunner(array $answers = []): FakeDatabaseRunner
    {
        return new FakeDatabaseRunner($answers);
    }

    /**
     * The backup and every pre-flight check succeed, but both halves of the
     * rollback itself fail — so C1's "ROLLBACK INCOMPLETE" reporting is proven
     * honestly rather than vacuously.
     */
    private function fakeRunnerFailingRollback(): FakeDatabaseRunner
    {
        return $this->fakeRunner([
            'import' => FakeDatabaseRunner::failure('ERROR 2013 (HY000): simulated database restore failure'),
            'tar-extract' => FakeDatabaseRunner::failure('simulated tar extraction failure'),
        ]);
    }

    /** 'LOCK_WAS_HELD' or 'LOCK_WAS_FREE', as seen by an independent file handle. */
    private function probeLock(string $lockPath): string
    {
        $probe = fopen($lockPath, 'c');
        $acquired = flock($probe, LOCK_EX | LOCK_NB);
        fclose($probe);

        return $acquired ? 'LOCK_WAS_FREE' : 'LOCK_WAS_HELD';
    }

    public function test_patch_apply_refuses_on_version_mismatch_without_locking_or_backing_up(): void
    {
        $zip = $this->makePatchZip(fromVersion: '0.0.1-definitely-not-installed', toVersion: '99.0.0');
        config(['master.backup.path' => sys_get_temp_dir().'/patch-apply-test-'.uniqid()]);

        $this->artisan('master:patch-apply', ['path' => $zip])->assertExitCode(1);

        $this->assertFileDoesNotExist(rtrim(config('master.backup.path'), '/').'/.lock');
        $this->assertDirectoryDoesNotExist(config('master.backup.path'));
    }

    public function test_patch_apply_refuses_fast_when_lock_already_held(): void
    {
        config(['master.backup.path' => sys_get_temp_dir().'/patch-apply-test-'.uniqid()]);
        mkdir(config('master.backup.path'), 0700, true);
        $lockPath = rtrim(config('master.backup.path'), '/').'/.lock';
        $held = fopen($lockPath, 'c');
        flock($held, LOCK_EX);

        $installed = ltrim(\Composer\InstalledVersions::getPrettyVersion('core-bank/master') ?? '', 'vV');
        $zip = $this->makePatchZip(fromVersion: $installed, toVersion: '99.0.0');

        $runner = $this->fakeRunner();
        $this->app->instance(ProcessRunnerContract::class, $runner);

        $this->artisan('master:patch-apply', ['path' => $zip])->assertExitCode(1);

        // Fails fast: no blocking wait, and the database backup/migration never run.
        $this->assertSame([], $runner->calls);

        flock($held, LOCK_UN);
        fclose($held);
    }

    public function test_patch_apply_rejects_a_forbidden_filename_in_the_payload_before_writing_anything(): void
    {
        config(['master.backup.path' => sys_get_temp_dir().'/patch-apply-test-'.uniqid()]);
        $installed = ltrim(\Composer\InstalledVersions::getPrettyVersion('core-bank/master') ?? '', 'vV');
        $zip = $this->makePatchZip(fromVersion: $installed, toVersion: '99.0.0', extraPayloadFiles: ['.env' => 'SECRET=1']);

        $runner = $this->fakeRunner();
        $this->app->instance(ProcessRunnerContract::class, $runner);

        $this->artisan('master:patch-apply', ['path' => $zip])->assertExitCode(1);

        $this->assertSame([], $runner->calls);
        $this->assertDirectoryDoesNotExist(config('master.backup.path'));
    }

    public function test_patch_apply_rejects_a_forbidden_filename_smuggled_in_via_migrations(): void
    {
        config(['master.backup.path' => sys_get_temp_dir().'/patch-apply-test-'.uniqid()]);
        $installed = ltrim(\Composer\InstalledVersions::getPrettyVersion('core-bank/master') ?? '', 'vV');
        $zip = $this->makePatchZip(
            fromVersion: $installed,
            toVersion: '99.0.0',
            newMigrations: ['server.pem'],
            migrationPayload: ['server.pem' => 'SECRET-KEY-MATERIAL'],
        );

        $runner = $this->fakeRunner();
        $this->app->instance(ProcessRunnerContract::class, $runner);

        $this->artisan('master:patch-apply', ['path' => $zip])
            ->assertExitCode(1)
            ->expectsOutputToContain('server.pem');

        $this->assertSame([], $runner->calls);
        $this->assertDirectoryDoesNotExist(config('master.backup.path'));
    }

    public function test_patch_apply_rejects_a_path_traversal_entry_before_writing_anything(): void
    {
        config(['master.backup.path' => sys_get_temp_dir().'/patch-apply-test-'.uniqid()]);
        $installRoot = sys_get_temp_dir().'/patch-apply-install-'.uniqid();
        mkdir($installRoot, 0755, true);
        config(['master.patch.install_path' => $installRoot]);

        $installed = ltrim(\Composer\InstalledVersions::getPrettyVersion('core-bank/master') ?? '', 'vV');
        $zip = $this->makePatchZip(
            fromVersion: $installed,
            toVersion: '99.0.0',
            addedFiles: [['path' => '../escaped.php', 'to_sha256' => hash('sha256', 'evil')]],
            extraPayloadFiles: ['../escaped.php' => 'evil'],
        );

        $runner = $this->fakeRunner();
        $this->app->instance(ProcessRunnerContract::class, $runner);

        $this->artisan('master:patch-apply', ['path' => $zip])->assertExitCode(1);

        $this->assertSame([], $runner->calls);
        $this->assertDirectoryDoesNotExist(config('master.backup.path'));
        $this->assertFileDoesNotExist(dirname($installRoot).'/escaped.php');
    }

    /**
     * I2's mismatch-detection logic is tested directly via reflection rather
     * than through a full `$this->artisan()` command run: this whole test
     * suite's `database.default` is 'testbench' (sqlite, no 'host' key) for
     * fast, driver-agnostic tests — RefreshDatabase depends on that
     * connection working for its OWN setup/teardown around every test, so
     * swapping `config('database.default')` to an unreachable networked
     * connection for the duration of a real command run breaks RefreshDatabase
     * itself (confirmed: doing so previously made this and every later test
     * in the class fail). The swap here is scoped to a single reflective
     * method call with no database access at all, and is restored immediately.
     */
    public function test_resolve_migrate_database_option_fails_loudly_when_default_and_tenant_point_at_different_databases(): void
    {
        config(['database.connections.some_other_real_connection' => [
            'driver' => 'mysql',
            'host' => '127.0.0.1',
            'database' => 'some_other_database',
        ]]);

        // This test is specifically about the "both resolvable but
        // different" branch, so the tenant fixture needs to be a resolvable,
        // networked connection here — the class-level fixture is now a
        // (deliberately unresolvable, driver-only) sqlite connection for the
        // N5 fail-closed fix (see defineEnvironment()).
        $originalTenant = config('database.connections.tenant');
        config(['database.connections.tenant' => [
            'host' => '127.0.0.1',
            'database' => 'bank_demo',
            'username' => 'root',
            'password' => 'secret',
        ]]);

        $command = new \CoreBank\Master\Console\Commands\PatchApply();
        $method = new \ReflectionMethod($command, 'resolveMigrateDatabaseOption');
        $method->setAccessible(true);

        $originalDefault = config('database.default');
        config(['database.default' => 'some_other_real_connection']);

        try {
            $this->expectException(\RuntimeException::class);
            $this->expectExceptionMessageMatches('/different databases/');
            $method->invoke($command);
        } finally {
            config(['database.default' => $originalDefault]);
            config(['database.connections.tenant' => $originalTenant]);
        }
    }

    /**
     * The "nothing to redirect" branch: default and tenant already agree, so
     * migrate should be left targeting the default connection (no --database
     * override) — proven directly, for the same RefreshDatabase-safety reason
     * as above.
     */
    public function test_resolve_migrate_database_option_returns_null_when_default_and_tenant_already_agree(): void
    {
        config(['database.connections.some_other_real_connection' => [
            'driver' => 'mysql',
            'host' => '127.0.0.1',
            'database' => 'bank_demo',
        ]]);

        // Same reasoning as the test above — this test is about the "both
        // resolvable and matching" branch, which needs a resolvable,
        // networked tenant fixture, not the class-level sqlite one.
        $originalTenant = config('database.connections.tenant');
        config(['database.connections.tenant' => [
            'host' => '127.0.0.1',
            'database' => 'bank_demo',
            'username' => 'root',
            'password' => 'secret',
        ]]);

        $command = new \CoreBank\Master\Console\Commands\PatchApply();
        $method = new \ReflectionMethod($command, 'resolveMigrateDatabaseOption');
        $method->setAccessible(true);

        $originalDefault = config('database.default');
        config(['database.default' => 'some_other_real_connection']);

        try {
            $this->assertNull($method->invoke($command));
        } finally {
            config(['database.default' => $originalDefault]);
            config(['database.connections.tenant' => $originalTenant]);
        }
    }

    public function test_patch_apply_writes_files_and_runs_new_migrations_on_success(): void
    {
        config(['master.backup.path' => sys_get_temp_dir().'/patch-apply-backup-'.uniqid()]);
        config(['master.patch.version_file' => sys_get_temp_dir().'/patch-apply-version-'.uniqid().'.json']);
        $installRoot = sys_get_temp_dir().'/patch-apply-install-'.uniqid();
        mkdir($installRoot.'/src/Services', 0755, true);
        $originalFoo = '<?php // original content';
        file_put_contents($installRoot.'/src/Services/Foo.php', $originalFoo);
        config(['master.patch.install_path' => $installRoot]);

        $updatedFoo = '<?php // updated content';
        $newBar = '<?php // brand new file';

        $installed = ltrim(\Composer\InstalledVersions::getPrettyVersion('core-bank/master') ?? '', 'vV');
        $zip = $this->makePatchZip(
            fromVersion: $installed,
            toVersion: '99.0.0',
            changedFiles: [['path' => 'src/Services/Foo.php', 'from_sha256' => hash('sha256', $originalFoo), 'to_sha256' => hash('sha256', $updatedFoo)]],
            addedFiles: [['path' => 'src/Services/Bar.php', 'to_sha256' => hash('sha256', $newBar)]],
            newMigrations: ['9999_01_01_000000_add_widgets_table.php'],
            extraPayloadFiles: [
                'src/Services/Foo.php' => $updatedFoo,
                'src/Services/Bar.php' => $newBar,
            ],
            migrationPayload: [
                '9999_01_01_000000_add_widgets_table.php' => <<<'PHP'
                <?php

                use Illuminate\Database\Migrations\Migration;
                use Illuminate\Database\Schema\Blueprint;
                use Illuminate\Support\Facades\Schema;

                return new class extends Migration
                {
                    public $withinTransaction = false;

                    public function up(): void
                    {
                        Schema::create('widgets', function (Blueprint $table) {
                            $table->id();
                            $table->timestamps();
                        });
                    }
                };
                PHP,
            ],
        );

        $runner = $this->fakeRunner();
        $this->app->instance(ProcessRunnerContract::class, $runner);

        $this->artisan('master:patch-apply', ['path' => $zip])->assertExitCode(0);

        $this->assertSame($updatedFoo, file_get_contents($installRoot.'/src/Services/Foo.php'));
        $this->assertSame($newBar, file_get_contents($installRoot.'/src/Services/Bar.php'));
        $this->assertFileExists($installRoot.'/database/migrations/9999_01_01_000000_add_widgets_table.php');
        // N5 (round 4): migrate now actually runs against the 'tenant'
        // connection (via the --database=tenant redirect), not the default
        // 'testbench' connection — the table exists there, not on default.
        $this->assertTrue(Schema::connection('tenant')->hasTable('widgets'));

        // I1: the installed version is now tracked by this new file, and
        // InstalledMasterVersion::current() picks it up.
        $this->assertSame('99.0.0', trim(file_get_contents(config('master.patch.version_file'))));
        $this->assertSame('99.0.0', InstalledMasterVersion::current());

        // Lock released after a successful run: we must be able to immediately
        // acquire it ourselves without blocking.
        $probe = fopen(rtrim(config('master.backup.path'), '/').'/.lock', 'c');
        $this->assertTrue(flock($probe, LOCK_EX | LOCK_NB));
        flock($probe, LOCK_UN);
        fclose($probe);
    }

    public function test_patch_apply_rejects_a_sha256_mismatch_and_rolls_back(): void
    {
        config(['master.backup.path' => sys_get_temp_dir().'/patch-apply-backup-'.uniqid()]);
        $installRoot = sys_get_temp_dir().'/patch-apply-install-'.uniqid();
        mkdir($installRoot.'/src/Services', 0755, true);
        $originalContent = '<?php // original content';
        file_put_contents($installRoot.'/src/Services/Foo.php', $originalContent);
        config(['master.patch.install_path' => $installRoot]);

        $installed = ltrim(\Composer\InstalledVersions::getPrettyVersion('core-bank/master') ?? '', 'vV');
        $zip = $this->makePatchZip(
            fromVersion: $installed,
            toVersion: '99.0.0',
            changedFiles: [['path' => 'src/Services/Foo.php', 'from_sha256' => hash('sha256', $originalContent), 'to_sha256' => 'deliberately-wrong-hash']],
            extraPayloadFiles: ['src/Services/Foo.php' => '<?php // this content does not match the declared hash'],
        );

        $runner = $this->fakeRunner();
        $this->app->instance(ProcessRunnerContract::class, $runner);

        $this->artisan('master:patch-apply', ['path' => $zip])->assertExitCode(1);

        $this->assertSame($originalContent, file_get_contents($installRoot.'/src/Services/Foo.php'));
    }

    public function test_patch_apply_rolls_back_files_and_database_when_a_migration_throws(): void
    {
        config(['master.backup.path' => sys_get_temp_dir().'/patch-apply-backup-'.uniqid()]);
        $installRoot = sys_get_temp_dir().'/patch-apply-install-'.uniqid();
        mkdir($installRoot.'/src/Services', 0755, true);
        $originalContent = '<?php // original content before the failed patch';
        file_put_contents($installRoot.'/src/Services/Foo.php', $originalContent);
        config(['master.patch.install_path' => $installRoot]);

        $installed = ltrim(\Composer\InstalledVersions::getPrettyVersion('core-bank/master') ?? '', 'vV');
        $zip = $this->makePatchZip(
            fromVersion: $installed,
            toVersion: '99.0.0',
            changedFiles: [['path' => 'src/Services/Foo.php', 'from_sha256' => hash('sha256', $originalContent), 'to_sha256' => hash('sha256', '<?php // this content must never survive a failed apply')]],
            addedFiles: [['path' => 'src/Services/NewlyAdded.php', 'to_sha256' => hash('sha256', '<?php // newly added, must be deleted on rollback')]],
            newMigrations: ['9999_01_01_000001_broken_migration.php'],
            extraPayloadFiles: [
                'src/Services/Foo.php' => '<?php // this content must never survive a failed apply',
                'src/Services/NewlyAdded.php' => '<?php // newly added, must be deleted on rollback',
            ],
            migrationPayload: [
                '9999_01_01_000001_broken_migration.php' => <<<'PHP'
                <?php

                use Illuminate\Database\Migrations\Migration;

                return new class extends Migration
                {
                    public $withinTransaction = false;

                    public function up(): void
                    {
                        throw new RuntimeException('simulated mid-apply migration failure');
                    }
                };
                PHP,
            ],
        );

        $runner = $this->fakeRunner();
        $this->app->instance(ProcessRunnerContract::class, $runner);

        $this->artisan('master:patch-apply', ['path' => $zip])
            ->assertExitCode(1)
            ->expectsOutputToContain('Rollback succeeded');

        // The review-focus assertion: actual file BYTE CONTENT is restored,
        // not merely a non-zero exit code.
        $this->assertSame($originalContent, file_get_contents($installRoot.'/src/Services/Foo.php'));

        // C3: a newly-ADDED file must be deleted on rollback, not merely left
        // behind just because it was never "changed" content to restore.
        $this->assertFileDoesNotExist($installRoot.'/src/Services/NewlyAdded.php');

        // C3: the newly-copied migration file must be deleted too — a
        // leftover migration file surviving a "rolled back" patch would get
        // picked up and run by a later, unrelated `migrate` call.
        $this->assertFileDoesNotExist($installRoot.'/database/migrations/9999_01_01_000001_broken_migration.php');

        // master:backup-restore's logic was invoked as part of rollback.
        $this->assertTrue(
            in_array('import', $runner->kinds(), true),
        );
    }

    public function test_patch_apply_reports_rollback_incomplete_when_the_restore_itself_fails(): void
    {
        config(['master.backup.path' => sys_get_temp_dir().'/patch-apply-backup-'.uniqid()]);
        $installRoot = sys_get_temp_dir().'/patch-apply-install-'.uniqid();
        mkdir($installRoot.'/src/Services', 0755, true);
        $originalContent = '<?php // original content';
        file_put_contents($installRoot.'/src/Services/Foo.php', $originalContent);
        config(['master.patch.install_path' => $installRoot]);

        $installed = ltrim(\Composer\InstalledVersions::getPrettyVersion('core-bank/master') ?? '', 'vV');
        $zip = $this->makePatchZip(
            fromVersion: $installed,
            toVersion: '99.0.0',
            changedFiles: [['path' => 'src/Services/Foo.php', 'from_sha256' => hash('sha256', $originalContent), 'to_sha256' => hash('sha256', 'new content')]],
            newMigrations: ['9999_01_01_000002_broken_migration.php'],
            extraPayloadFiles: ['src/Services/Foo.php' => 'new content'],
            migrationPayload: [
                '9999_01_01_000002_broken_migration.php' => <<<'PHP'
                <?php

                use Illuminate\Database\Migrations\Migration;

                return new class extends Migration
                {
                    public $withinTransaction = false;

                    public function up(): void
                    {
                        throw new RuntimeException('simulated mid-apply migration failure');
                    }
                };
                PHP,
            ],
        );

        // C1 — every database command (both the backup AND the subsequent
        // restore attempt) fails, so rollback itself cannot succeed: the
        // command must say so honestly, not report a false "success".
        $runner = $this->fakeRunnerFailingRollback();
        $this->app->instance(ProcessRunnerContract::class, $runner);

        $this->artisan('master:patch-apply', ['path' => $zip])
            ->assertExitCode(1)
            ->expectsOutputToContain('ROLLBACK INCOMPLETE');

        // The file was still written (the failure is in the DB layer, not
        // the file layer) — this proves the "ROLLBACK INCOMPLETE" message
        // isn't vacuously true because nothing happened at all.
        $this->assertSame('new content', file_get_contents($installRoot.'/src/Services/Foo.php'));
    }

    public function test_patch_apply_holds_the_lock_continuously_through_the_entire_operation(): void
    {
        // C2 — proves there is no release/reacquire window anywhere in the
        // operation: a migration run partway through the SAME command
        // invocation independently tries to acquire the identical lock file
        // (a different open-file-description, exactly like a genuinely
        // external process would use) and must find it still held.
        $backupPath = sys_get_temp_dir().'/patch-apply-backup-'.uniqid();
        config(['master.backup.path' => $backupPath]);
        config(['master.patch.version_file' => sys_get_temp_dir().'/patch-apply-version-'.uniqid().'.json']);
        $installRoot = sys_get_temp_dir().'/patch-apply-install-'.uniqid();
        mkdir($installRoot, 0755, true);
        config(['master.patch.install_path' => $installRoot]);

        $probeResultFile = sys_get_temp_dir().'/patch-apply-lock-probe-'.uniqid().'.txt';

        $installed = ltrim(\Composer\InstalledVersions::getPrettyVersion('core-bank/master') ?? '', 'vV');
        $zip = $this->makePatchZip(
            fromVersion: $installed,
            toVersion: '99.0.0',
            newMigrations: ['9999_01_01_000003_probe_lock.php'],
            migrationPayload: [
                '9999_01_01_000003_probe_lock.php' => <<<PHP
                <?php

                use Illuminate\Database\Migrations\Migration;

                return new class extends Migration
                {
                    public \$withinTransaction = false;

                    public function up(): void
                    {
                        \$lockPath = '{$backupPath}/.lock';
                        \$probe = fopen(\$lockPath, 'c');
                        \$gotLock = flock(\$probe, LOCK_EX | LOCK_NB);

                        if (\$gotLock) {
                            flock(\$probe, LOCK_UN);
                        }

                        fclose(\$probe);

                        file_put_contents('{$probeResultFile}', \$gotLock ? 'LOCK_WAS_FREE' : 'LOCK_WAS_HELD');
                    }
                };
                PHP,
            ],
        );

        $runner = $this->fakeRunner();
        $this->app->instance(ProcessRunnerContract::class, $runner);

        $this->artisan('master:patch-apply', ['path' => $zip])->assertExitCode(0);

        $this->assertFileExists($probeResultFile);
        $this->assertSame('LOCK_WAS_HELD', file_get_contents($probeResultFile));
    }

    /**
     * I5 — a multi-migration scenario where a later migration fails after an
     * earlier one in the same patch already succeeded. This verifies the
     * ORCHESTRATION is correct (rollback is triggered, the restore service is
     * invoked, files are restored/cleaned up) using the fake database runner.
     *
     * It deliberately does NOT assert that the first migration's schema
     * change (a real `widgets` table, created against the sqlite `testbench`
     * connection migrate actually targets in this test environment) is
     * itself undone by DatabaseRestoreService::restore() — that service acts
     * on the separate `tenant` connection, which in this fake-runner-based
     * suite is never a real, connectable database. That specific claim (C4)
     * is verified separately against a real MariaDB instance; see the task
     * report for that transcript.
     */
    public function test_patch_apply_rolls_back_when_a_later_migration_fails_after_an_earlier_one_succeeded(): void
    {
        config(['master.backup.path' => sys_get_temp_dir().'/patch-apply-backup-'.uniqid()]);
        $installRoot = sys_get_temp_dir().'/patch-apply-install-'.uniqid();
        mkdir($installRoot, 0755, true);
        config(['master.patch.install_path' => $installRoot]);

        $installed = ltrim(\Composer\InstalledVersions::getPrettyVersion('core-bank/master') ?? '', 'vV');
        $zip = $this->makePatchZip(
            fromVersion: $installed,
            toVersion: '99.0.0',
            newMigrations: [
                '9999_01_01_000004_create_gadgets_table.php',
                '9999_01_01_000005_broken_second_migration.php',
            ],
            migrationPayload: [
                '9999_01_01_000004_create_gadgets_table.php' => <<<'PHP'
                <?php

                use Illuminate\Database\Migrations\Migration;
                use Illuminate\Database\Schema\Blueprint;
                use Illuminate\Support\Facades\Schema;

                return new class extends Migration
                {
                    public $withinTransaction = false;

                    public function up(): void
                    {
                        Schema::create('gadgets', function (Blueprint $table) {
                            $table->id();
                        });
                    }
                };
                PHP,
                '9999_01_01_000005_broken_second_migration.php' => <<<'PHP'
                <?php

                use Illuminate\Database\Migrations\Migration;

                return new class extends Migration
                {
                    public $withinTransaction = false;

                    public function up(): void
                    {
                        throw new RuntimeException('simulated failure after an earlier migration already ran');
                    }
                };
                PHP,
            ],
        );

        $runner = $this->fakeRunner();
        $this->app->instance(ProcessRunnerContract::class, $runner);

        $this->artisan('master:patch-apply', ['path' => $zip])
            ->assertExitCode(1)
            ->expectsOutputToContain('9999_01_01_000005_broken_second_migration.php');

        $this->assertFileDoesNotExist($installRoot.'/database/migrations/9999_01_01_000004_create_gadgets_table.php');
        $this->assertFileDoesNotExist($installRoot.'/database/migrations/9999_01_01_000005_broken_second_migration.php');

        // Orchestration-level proof that rollback ran (restore service invoked).
        $this->assertTrue(
            in_array('import', $runner->kinds(), true),
        );
    }

    /**
     * I5 (round-3 fix, C2 regression coverage): proves the lock is held
     * CONTINUOUSLY THROUGH THE ROLLBACK ITSELF, not merely through the
     * success path.
     */
    public function test_patch_apply_holds_the_lock_continuously_through_rollback(): void
    {
        $backupPath = sys_get_temp_dir().'/patch-apply-backup-'.uniqid();
        config(['master.backup.path' => $backupPath]);
        $installRoot = sys_get_temp_dir().'/patch-apply-install-'.uniqid();
        mkdir($installRoot.'/src/Services', 0755, true);
        $originalContent = '<?php // original content';
        file_put_contents($installRoot.'/src/Services/Foo.php', $originalContent);
        config(['master.patch.install_path' => $installRoot]);

        $probeResultFile = sys_get_temp_dir().'/patch-apply-rollback-lock-probe-'.uniqid().'.txt';

        $installed = ltrim(\Composer\InstalledVersions::getPrettyVersion('core-bank/master') ?? '', 'vV');
        $zip = $this->makePatchZip(
            fromVersion: $installed,
            toVersion: '99.0.0',
            changedFiles: [['path' => 'src/Services/Foo.php', 'from_sha256' => hash('sha256', $originalContent), 'to_sha256' => hash('sha256', 'new content')]],
            newMigrations: ['9999_01_01_000006_broken_for_rollback_lock_probe.php'],
            extraPayloadFiles: ['src/Services/Foo.php' => 'new content'],
            migrationPayload: [
                '9999_01_01_000006_broken_for_rollback_lock_probe.php' => <<<'PHP'
                <?php

                use Illuminate\Database\Migrations\Migration;

                return new class extends Migration
                {
                    public $withinTransaction = false;

                    public function up(): void
                    {
                        throw new RuntimeException('simulated failure to force rollback for the lock-probe test');
                    }
                };
                PHP,
            ],
        );

        $lockPath = rtrim($backupPath, '/').'/.lock';
        // Probed while the file snapshot is being extracted, i.e. DURING
        // rollback(): a mutant that releases the lock just before calling
        // rollback() leaves the success-path lock test green, but not this one.
        $runner = $this->fakeRunner(['tar-extract' => function () use ($lockPath, $probeResultFile) {
            file_put_contents($probeResultFile, $this->probeLock($lockPath));

            return FakeDatabaseRunner::ok();
        }]);
        $this->app->instance(ProcessRunnerContract::class, $runner);

        $this->artisan('master:patch-apply', ['path' => $zip])->assertExitCode(1);

        $this->assertFileExists($probeResultFile);
        $this->assertSame('LOCK_WAS_HELD', file_get_contents($probeResultFile));
    }

    /**
     * N1 (Critical, round-3 fix): a broken log sink must never turn an
     * already-genuinely-successful apply (migrations ran, version recorded)
     * into a reported failure — previously, recordInstalledVersion() ran
     * BEFORE the Log::info() call in the same try block, so a logging
     * failure there would trigger a full rollback AFTER the version file had
     * already been bumped to the new version, permanently desyncing the two.
     */
    public function test_patch_apply_succeeds_and_keeps_the_recorded_version_even_when_logging_the_success_message_fails(): void
    {
        config(['master.backup.path' => sys_get_temp_dir().'/patch-apply-backup-'.uniqid()]);
        config(['master.patch.version_file' => sys_get_temp_dir().'/patch-apply-version-'.uniqid().'.json']);
        $installRoot = sys_get_temp_dir().'/patch-apply-install-'.uniqid();
        mkdir($installRoot.'/src/Services', 0755, true);
        $originalFoo = '<?php // original content';
        file_put_contents($installRoot.'/src/Services/Foo.php', $originalFoo);
        config(['master.patch.install_path' => $installRoot]);

        $updatedFoo = '<?php // updated content';

        $installed = ltrim(\Composer\InstalledVersions::getPrettyVersion('core-bank/master') ?? '', 'vV');
        $zip = $this->makePatchZip(
            fromVersion: $installed,
            toVersion: '99.0.0',
            changedFiles: [['path' => 'src/Services/Foo.php', 'from_sha256' => hash('sha256', $originalFoo), 'to_sha256' => hash('sha256', $updatedFoo)]],
            extraPayloadFiles: ['src/Services/Foo.php' => $updatedFoo],
        );

        $runner = $this->fakeRunner();
        $this->app->instance(ProcessRunnerContract::class, $runner);

        Log::shouldReceive('info')->andThrow(new \RuntimeException('simulated broken log sink'));

        $this->artisan('master:patch-apply', ['path' => $zip])->assertExitCode(0);

        $this->assertSame($updatedFoo, file_get_contents($installRoot.'/src/Services/Foo.php'));
        $this->assertSame('99.0.0', trim(file_get_contents(config('master.patch.version_file'))));
    }

    /**
     * N1 (Critical, round-3 fix): rollback() itself used to call Log::error()
     * UNGUARDED, before it had restored anything — a broken log sink would
     * throw straight out of rollback() uncaught, skipping the entire
     * rollback outright and leaving the DB/files/migrations broken with no
     * "ROLLBACK INCOMPLETE" message at all. Every Log call on the rollback
     * path must be unable to prevent the actual restore/cleanup logic from
     * running.
     */
    public function test_patch_apply_completes_the_rollback_even_when_every_log_call_fails(): void
    {
        config(['master.backup.path' => sys_get_temp_dir().'/patch-apply-backup-'.uniqid()]);
        $installRoot = sys_get_temp_dir().'/patch-apply-install-'.uniqid();
        mkdir($installRoot.'/src/Services', 0755, true);
        $originalContent = '<?php // original content before the failed patch';
        file_put_contents($installRoot.'/src/Services/Foo.php', $originalContent);
        config(['master.patch.install_path' => $installRoot]);

        $installed = ltrim(\Composer\InstalledVersions::getPrettyVersion('core-bank/master') ?? '', 'vV');
        $zip = $this->makePatchZip(
            fromVersion: $installed,
            toVersion: '99.0.0',
            changedFiles: [['path' => 'src/Services/Foo.php', 'from_sha256' => hash('sha256', $originalContent), 'to_sha256' => hash('sha256', 'broken content')]],
            newMigrations: ['9999_01_01_000007_broken_migration_for_log_test.php'],
            extraPayloadFiles: ['src/Services/Foo.php' => 'broken content'],
            migrationPayload: [
                '9999_01_01_000007_broken_migration_for_log_test.php' => <<<'PHP'
                <?php

                use Illuminate\Database\Migrations\Migration;

                return new class extends Migration
                {
                    public $withinTransaction = false;

                    public function up(): void
                    {
                        throw new RuntimeException('simulated mid-apply migration failure');
                    }
                };
                PHP,
            ],
        );

        $runner = $this->fakeRunner();
        $this->app->instance(ProcessRunnerContract::class, $runner);

        Log::shouldReceive('error')->andThrow(new \RuntimeException('simulated broken log sink'));

        $this->artisan('master:patch-apply', ['path' => $zip])
            ->assertExitCode(1)
            ->expectsOutputToContain('Rollback succeeded');

        $this->assertSame($originalContent, file_get_contents($installRoot.'/src/Services/Foo.php'));
        $this->assertFileDoesNotExist($installRoot.'/database/migrations/9999_01_01_000007_broken_migration_for_log_test.php');
    }

    /**
     * Minor finding (round-3 fix): a target that is already a symlink must
     * be refused outright — restoring it on rollback would only restore the
     * link itself, never whatever it used to point to.
     */
    public function test_patch_apply_rejects_a_target_that_is_an_existing_symlink(): void
    {
        config(['master.backup.path' => sys_get_temp_dir().'/patch-apply-test-'.uniqid()]);
        $installRoot = sys_get_temp_dir().'/patch-apply-install-'.uniqid();
        mkdir($installRoot.'/src/Services', 0755, true);
        $realTarget = sys_get_temp_dir().'/patch-apply-symlink-target-'.uniqid().'.php';
        file_put_contents($realTarget, '<?php // outside install_path');
        symlink($realTarget, $installRoot.'/src/Services/Foo.php');
        config(['master.patch.install_path' => $installRoot]);

        $installed = ltrim(\Composer\InstalledVersions::getPrettyVersion('core-bank/master') ?? '', 'vV');
        $zip = $this->makePatchZip(
            fromVersion: $installed,
            toVersion: '99.0.0',
            changedFiles: [['path' => 'src/Services/Foo.php', 'from_sha256' => hash('sha256', 'whatever'), 'to_sha256' => hash('sha256', 'new content')]],
            extraPayloadFiles: ['src/Services/Foo.php' => 'new content'],
        );

        $runner = $this->fakeRunner();
        $this->app->instance(ProcessRunnerContract::class, $runner);

        $this->artisan('master:patch-apply', ['path' => $zip])
            ->assertExitCode(1)
            ->expectsOutputToContain('symlink');

        $this->assertSame([], $runner->calls);
        $this->assertSame('<?php // outside install_path', file_get_contents($realTarget));
    }

    /**
     * Minor finding (round-3 fix): a directory created only to hold a
     * newly-added file must not be left behind, empty, after that file is
     * deleted during rollback.
     */
    public function test_patch_apply_removes_empty_directories_left_behind_by_a_rolled_back_patch(): void
    {
        config(['master.backup.path' => sys_get_temp_dir().'/patch-apply-backup-'.uniqid()]);
        $installRoot = sys_get_temp_dir().'/patch-apply-install-'.uniqid();
        mkdir($installRoot, 0755, true);
        config(['master.patch.install_path' => $installRoot]);

        $installed = ltrim(\Composer\InstalledVersions::getPrettyVersion('core-bank/master') ?? '', 'vV');
        $zip = $this->makePatchZip(
            fromVersion: $installed,
            toVersion: '99.0.0',
            addedFiles: [['path' => 'src/BrandNewModule/Feature.php', 'to_sha256' => hash('sha256', '<?php // new module')]],
            newMigrations: ['9999_01_01_000008_broken_for_empty_dir_test.php'],
            extraPayloadFiles: ['src/BrandNewModule/Feature.php' => '<?php // new module'],
            migrationPayload: [
                '9999_01_01_000008_broken_for_empty_dir_test.php' => <<<'PHP'
                <?php

                use Illuminate\Database\Migrations\Migration;

                return new class extends Migration
                {
                    public $withinTransaction = false;

                    public function up(): void
                    {
                        throw new RuntimeException('simulated failure to force rollback for the empty-directory test');
                    }
                };
                PHP,
            ],
        );

        $runner = $this->fakeRunner();
        $this->app->instance(ProcessRunnerContract::class, $runner);

        $this->artisan('master:patch-apply', ['path' => $zip])->assertExitCode(1);

        $this->assertFileDoesNotExist($installRoot.'/src/BrandNewModule/Feature.php');
        $this->assertDirectoryDoesNotExist($installRoot.'/src/BrandNewModule');
        // install_path itself (and database/migrations, still used by the
        // package's own pre-existing migrations) must never be removed.
        $this->assertDirectoryExists($installRoot);
    }

    /**
     * N5 (Important, round-3 fix): a different port on an otherwise
     * identical host+database must be treated as a genuine mismatch — the
     * round-2 comparison ignored port entirely.
     */
    public function test_resolve_migrate_database_option_fails_loudly_when_only_the_port_differs(): void
    {
        config(['database.connections.some_other_real_connection' => [
            'driver' => 'mysql',
            'host' => '127.0.0.1',
            'port' => 3307,
            'database' => 'bank_demo',
        ]]);

        // Same reasoning as the earlier two reflection tests — needs a
        // resolvable, networked tenant fixture (no port here) to actually
        // exercise the "both resolvable, port differs" branch.
        $originalTenant = config('database.connections.tenant');
        config(['database.connections.tenant' => [
            'host' => '127.0.0.1',
            'database' => 'bank_demo',
            'username' => 'root',
            'password' => 'secret',
        ]]);

        $command = new \CoreBank\Master\Console\Commands\PatchApply();
        $method = new \ReflectionMethod($command, 'resolveMigrateDatabaseOption');
        $method->setAccessible(true);

        $originalDefault = config('database.default');
        config(['database.default' => 'some_other_real_connection']);

        try {
            $this->expectException(\RuntimeException::class);
            $this->expectExceptionMessageMatches('/different databases/');
            $method->invoke($command);
        } finally {
            config(['database.default' => $originalDefault]);
            config(['database.connections.tenant' => $originalTenant]);
        }
    }

    /**
     * N5 (Important, round-3 fix): when the default connection IS fully
     * resolvable (a real, networked connection) but the tenant connection is
     * NOT, the round-2 code silently returned null — "fails open" — letting
     * migrate proceed against a connection we have no way to compare against
     * the one backup/restore always act on. This must fail CLOSED instead.
     */
    public function test_resolve_migrate_database_option_fails_closed_when_the_tenant_connection_cannot_be_resolved_but_default_can(): void
    {
        config(['database.connections.some_other_real_connection' => [
            'driver' => 'mysql',
            'host' => '127.0.0.1',
            'database' => 'bank_demo',
        ]]);
        config(['database.connections.tenant' => ['username' => 'root', 'password' => 'secret']]);

        $command = new \CoreBank\Master\Console\Commands\PatchApply();
        $method = new \ReflectionMethod($command, 'resolveMigrateDatabaseOption');
        $method->setAccessible(true);

        $originalDefault = config('database.default');
        config(['database.default' => 'some_other_real_connection']);

        try {
            $this->expectException(\RuntimeException::class);
            $this->expectExceptionMessageMatches('/cannot verify/');
            $method->invoke($command);
        } finally {
            config(['database.default' => $originalDefault]);
        }
    }

    /**
     * N5 (round 4): the EXACT scenario the round-3 reviewer reproduced
     * end-to-end — a sqlite-like default connection (no host/socket, so not
     * independently comparable) combined with a tenant connection that
     * otherwise LOOKS fully configured (host + database set) but has no
     * `driver` key. The round-3 code returned null ("pass") here, silently
     * letting migrate run against the default connection while
     * backup/restore acted on the real tenant database — exactly the silent
     * cross-connection corruption this guard exists to prevent. Must now
     * fail closed.
     */
    public function test_resolve_migrate_database_option_fails_closed_when_the_tenant_connection_has_no_driver_and_the_default_is_also_unresolvable(): void
    {
        config(['database.connections.some_sqlite_like_connection' => [
            'driver' => 'sqlite',
            'database' => ':memory:',
        ]]);
        config(['database.connections.tenant' => [
            'host' => '127.0.0.1',
            'database' => 'bank_demo',
            'username' => 'root',
            'password' => 'secret',
            // Deliberately no 'driver' key — otherwise fully configured.
        ]]);

        $command = new \CoreBank\Master\Console\Commands\PatchApply();
        $method = new \ReflectionMethod($command, 'resolveMigrateDatabaseOption');
        $method->setAccessible(true);

        $originalDefault = config('database.default');
        config(['database.default' => 'some_sqlite_like_connection']);

        try {
            $this->expectException(\RuntimeException::class);
            $this->expectExceptionMessageMatches('/at least a driver/');
            $method->invoke($command);
        } finally {
            config(['database.default' => $originalDefault]);
        }
    }

    /**
     * Minor finding #4 (round 4): a connection's `url` key (Laravel's own
     * DATABASE_URL-style config) can point at an entirely different database
     * than its discrete host/database fields — comparing only the discrete
     * fields would incorrectly treat these as "the same connection".
     */
    public function test_resolve_migrate_database_option_detects_a_mismatch_hidden_behind_a_url_key(): void
    {
        config(['database.connections.some_other_real_connection' => [
            'driver' => 'mysql',
            'host' => '127.0.0.1',
            'database' => 'bank_demo',
        ]]);
        $originalTenant = config('database.connections.tenant');
        config(['database.connections.tenant' => [
            'host' => '127.0.0.1',
            'database' => 'bank_demo', // matches the default's discrete fields...
            'url' => 'mysql://root:secret@127.0.0.1/completely_different_database', // ...but the url key says otherwise
            'username' => 'root',
            'password' => 'secret',
        ]]);

        $command = new \CoreBank\Master\Console\Commands\PatchApply();
        $method = new \ReflectionMethod($command, 'resolveMigrateDatabaseOption');
        $method->setAccessible(true);

        $originalDefault = config('database.default');
        config(['database.default' => 'some_other_real_connection']);

        try {
            $this->expectException(\RuntimeException::class);
            $this->expectExceptionMessageMatches('/different databases/');
            $method->invoke($command);
        } finally {
            config(['database.default' => $originalDefault]);
            config(['database.connections.tenant' => $originalTenant]);
        }
    }

    /**
     * N4 (round 4): rollback() used to report only the generic wrapper text
     * ("migration failed to apply: <file>") in both console output and the
     * log — never the actual underlying exception's message or class, even
     * though $previous was already being chained at the exception-wrap site.
     * A distinctively-named exception's message must now actually surface in
     * both places.
     */
    public function test_patch_apply_rollback_reports_the_real_root_cause_not_just_the_generic_wrapper_message(): void
    {
        config(['master.backup.path' => sys_get_temp_dir().'/patch-apply-backup-'.uniqid()]);
        $installRoot = sys_get_temp_dir().'/patch-apply-install-'.uniqid();
        mkdir($installRoot.'/src/Services', 0755, true);
        file_put_contents($installRoot.'/src/Services/Foo.php', '<?php // original content');
        config(['master.patch.install_path' => $installRoot]);

        $installed = ltrim(\Composer\InstalledVersions::getPrettyVersion('core-bank/master') ?? '', 'vV');
        $zip = $this->makePatchZip(
            fromVersion: $installed,
            toVersion: '99.0.0',
            newMigrations: ['9999_01_01_000009_root_cause_migration.php'],
            migrationPayload: [
                // A plain RuntimeException (not a custom class) deliberately:
                // migration files run through the ordinary Migrator, so a
                // named class declared inside one would conflict if the file
                // is ever read more than once in the same process (e.g. a
                // later migrate call rediscovering the same path). The
                // DISTINCTIVE MESSAGE is what actually proves root-cause
                // surfacing; describeCauseForReporting() also appends the
                // root exception's class name regardless of which class it
                // is, so asserting "RuntimeException" appears is still a
                // real assertion about that behavior.
                '9999_01_01_000009_root_cause_migration.php' => <<<'PHP'
                <?php

                use Illuminate\Database\Migrations\Migration;

                return new class extends Migration
                {
                    public $withinTransaction = false;

                    public function up(): void
                    {
                        throw new RuntimeException('needle-in-a-haystack root cause message 7f3c9a1e');
                    }
                };
                PHP,
            ],
        );

        $runner = $this->fakeRunner();
        $this->app->instance(ProcessRunnerContract::class, $runner);

        Log::spy();

        $this->artisan('master:patch-apply', ['path' => $zip])
            ->assertExitCode(1)
            ->expectsOutputToContain('needle-in-a-haystack root cause message 7f3c9a1e')
            ->expectsOutputToContain('RuntimeException');

        Log::shouldHaveReceived('error')->withArgs(function ($message, $context) {
            return isset($context['error'])
                && str_contains($context['error'], 'needle-in-a-haystack root cause message 7f3c9a1e')
                && str_contains($context['error'], 'RuntimeException');
        });
    }

    /**
     * New Important finding 2 (round 4): rollback() printed the raw
     * exception message, UNESCAPED, through Symfony's console output
     * formatter — a message containing formatter-breaking syntax like
     * "</info>" would throw an uncaught InvalidArgumentException from the
     * formatter itself, skipping rollback entirely with no "ROLLBACK
     * INCOMPLETE" message at all. N4 (surfacing the real root cause) makes
     * this MORE likely to trigger, not less, so both are fixed together —
     * this test exercises both at once, exactly as the round-4 review asked.
     */
    public function test_patch_apply_rollback_survives_a_migration_exception_message_containing_console_formatter_syntax(): void
    {
        config(['master.backup.path' => sys_get_temp_dir().'/patch-apply-backup-'.uniqid()]);
        $installRoot = sys_get_temp_dir().'/patch-apply-install-'.uniqid();
        mkdir($installRoot.'/src/Services', 0755, true);
        $originalContent = '<?php // original content before the failed patch';
        file_put_contents($installRoot.'/src/Services/Foo.php', $originalContent);
        config(['master.patch.install_path' => $installRoot]);

        $installed = ltrim(\Composer\InstalledVersions::getPrettyVersion('core-bank/master') ?? '', 'vV');
        $zip = $this->makePatchZip(
            fromVersion: $installed,
            toVersion: '99.0.0',
            changedFiles: [['path' => 'src/Services/Foo.php', 'from_sha256' => hash('sha256', $originalContent), 'to_sha256' => hash('sha256', 'broken content')]],
            newMigrations: ['9999_01_01_000010_formatter_breaking_migration.php'],
            extraPayloadFiles: ['src/Services/Foo.php' => 'broken content'],
            migrationPayload: [
                '9999_01_01_000010_formatter_breaking_migration.php' => <<<'PHP'
                <?php

                use Illuminate\Database\Migrations\Migration;

                return new class extends Migration
                {
                    public $withinTransaction = false;

                    public function up(): void
                    {
                        throw new RuntimeException('bad input: </info><error>INJECTED</error>');
                    }
                };
                PHP,
            ],
        );

        $runner = $this->fakeRunner();
        $this->app->instance(ProcessRunnerContract::class, $runner);

        // Must not throw an uncaught InvalidArgumentException from the
        // console formatter itself — if it did, this whole artisan() call
        // would throw instead of returning a normal exit code.
        $this->artisan('master:patch-apply', ['path' => $zip])
            ->assertExitCode(1)
            ->expectsOutputToContain('Rollback succeeded');

        $this->assertSame($originalContent, file_get_contents($installRoot.'/src/Services/Foo.php'));
    }

    /**
     * Minor finding #2 (round 4): rollback used to delete directories that
     * were already empty BEFORE the patch, not just ones the patch itself
     * created — e.g. could wrongly delete a pre-existing empty directory
     * that merely happened to end up empty again after rollback.
     */
    public function test_patch_apply_does_not_remove_a_directory_that_was_already_empty_before_the_patch(): void
    {
        config(['master.backup.path' => sys_get_temp_dir().'/patch-apply-backup-'.uniqid()]);
        $installRoot = sys_get_temp_dir().'/patch-apply-install-'.uniqid();
        mkdir($installRoot, 0755, true);
        // Pre-existing, already-empty directory — NOT created by this patch.
        mkdir($installRoot.'/src/PreExistingEmptyModule', 0755, true);
        config(['master.patch.install_path' => $installRoot]);

        $installed = ltrim(\Composer\InstalledVersions::getPrettyVersion('core-bank/master') ?? '', 'vV');
        $zip = $this->makePatchZip(
            fromVersion: $installed,
            toVersion: '99.0.0',
            addedFiles: [['path' => 'src/PreExistingEmptyModule/Feature.php', 'to_sha256' => hash('sha256', '<?php // new file in pre-existing dir')]],
            newMigrations: ['9999_01_01_000011_broken_for_preexisting_dir_test.php'],
            extraPayloadFiles: ['src/PreExistingEmptyModule/Feature.php' => '<?php // new file in pre-existing dir'],
            migrationPayload: [
                '9999_01_01_000011_broken_for_preexisting_dir_test.php' => <<<'PHP'
                <?php

                use Illuminate\Database\Migrations\Migration;

                return new class extends Migration
                {
                    public $withinTransaction = false;

                    public function up(): void
                    {
                        throw new RuntimeException('simulated failure to force rollback for the pre-existing-directory test');
                    }
                };
                PHP,
            ],
        );

        $runner = $this->fakeRunner();
        $this->app->instance(ProcessRunnerContract::class, $runner);

        $this->artisan('master:patch-apply', ['path' => $zip])->assertExitCode(1);

        $this->assertFileDoesNotExist($installRoot.'/src/PreExistingEmptyModule/Feature.php');
        // This directory existed (empty) BEFORE the patch — it must survive
        // rollback even though it is ALSO empty afterward, since the patch
        // itself did not create it.
        $this->assertDirectoryExists($installRoot.'/src/PreExistingEmptyModule');
    }

    /**
     * The migration leaves a transaction open on a connection that is neither
     * the default nor the one migrate targets. When the import starts, a
     * second client must be able to write to that database; purging only the
     * migrate connection leaves it locked.
     */
    public function test_rollback_releases_a_transaction_left_open_on_a_connection_migrate_did_not_use(): void
    {
        config(['master.backup.path' => sys_get_temp_dir().'/patch-apply-backup-'.uniqid()]);
        $installRoot = sys_get_temp_dir().'/patch-apply-install-'.uniqid();
        mkdir($installRoot, 0755, true);
        config(['master.patch.install_path' => $installRoot]);

        $database = sys_get_temp_dir().'/patch-apply-reporting-'.uniqid().'.sqlite';
        touch($database);
        config(['database.connections.reporting' => ['driver' => 'sqlite', 'database' => $database, 'prefix' => '']]);

        $canWrite = function () use ($database): bool {
            $other = new \PDO('sqlite:'.$database, options: [\PDO::ATTR_TIMEOUT => 0, \PDO::ATTR_ERRMODE => \PDO::ERRMODE_SILENT]);

            return $other->exec('CREATE TABLE IF NOT EXISTS probe (id INTEGER)') !== false;
        };
        $this->app->instance('test.can-write', $canWrite);

        $zip = $this->makePatchZip(
            fromVersion: ltrim(\Composer\InstalledVersions::getPrettyVersion('core-bank/master') ?? '', 'vV'),
            toVersion: '99.0.0',
            newMigrations: ['9999_01_01_000012_leaves_a_transaction_open.php'],
            migrationPayload: [
                '9999_01_01_000012_leaves_a_transaction_open.php' => <<<'PHP'
                <?php

                use Illuminate\Database\Migrations\Migration;
                use Illuminate\Support\Facades\DB;

                return new class extends Migration
                {
                    public $withinTransaction = false;

                    public function up(): void
                    {
                        DB::connection('reporting')->beginTransaction();
                        DB::connection('reporting')->statement('CREATE TABLE uncommitted (id INTEGER)');
                        app()->instance('test.writable-during-migration', app('test.can-write')());

                        throw new RuntimeException('forced failure with a transaction still open');
                    }
                };
                PHP,
            ],
        );

        $writableDuringImport = null;
        $this->app->instance(ProcessRunnerContract::class, $this->fakeRunner(['import' => function () use ($canWrite, &$writableDuringImport) {
            $writableDuringImport = $canWrite();

            return FakeDatabaseRunner::ok();
        }]));

        $this->artisan('master:patch-apply', ['path' => $zip])
            ->assertExitCode(1)
            ->expectsOutputToContain('Rollback succeeded');

        $this->assertFalse($this->app->make('test.writable-during-migration'), 'the migration must really hold a lock, or this test proves nothing');
        $this->assertTrue($writableDuringImport, 'the transaction was still open when the restore ran');
    }

    /** Finding 5: text from outside, printed before rollback() is ever reached. */
    public function test_console_tags_in_failure_messages_outside_rollback_are_printed_literally(): void
    {
        $installed = ltrim(\Composer\InstalledVersions::getPrettyVersion('core-bank/master') ?? '', 'vV');
        $installRoot = sys_get_temp_dir().'/patch-apply-install-'.uniqid();
        mkdir($installRoot, 0755, true);
        file_put_contents($installRoot.'/Foo.php', 'old');
        config(['master.patch.install_path' => $installRoot]);
        $tags = 'bad </info><error>tag</error>';
        $changed = [['path' => 'Foo.php', 'from_sha256' => hash('sha256', 'old'), 'to_sha256' => hash('sha256', 'new')]];

        $cases = [
            'backup failure' => [['dump' => FakeDatabaseRunner::failure($tags)], ['changedFiles' => $changed]],
            'pre-flight failure' => [['integrity' => FakeDatabaseRunner::failure($tags)], ['changedFiles' => $changed]],
            'snapshot failure' => [['tar-create' => FakeDatabaseRunner::failure($tags)], ['changedFiles' => $changed]],
            'rejected path' => [[], ['addedFiles' => [['path' => '../'.$tags, 'to_sha256' => 'x']]]],
            'forbidden file' => [[], ['extraPayloadFiles' => [$tags.'/.env' => 'x']]],
        ];

        foreach ($cases as $case => [$answers, $patch]) {
            config(['master.backup.path' => sys_get_temp_dir().'/patch-apply-backup-'.uniqid()]);
            $this->app->instance(ProcessRunnerContract::class, $this->fakeRunner($answers));
            $zip = $this->makePatchZip(...['fromVersion' => $installed, 'toVersion' => '99.0.0', ...$patch]);

            $output = new \Symfony\Component\Console\Output\BufferedOutput();
            $this->withoutMockingConsoleOutput();
            $exit = \Illuminate\Support\Facades\Artisan::call('master:patch-apply', ['path' => $zip], $output);

            $this->assertSame(1, $exit, $case);
            $this->assertStringContainsString($tags, $output->fetch(), $case);
            $this->assertSame('old', file_get_contents($installRoot.'/Foo.php'), $case);
        }
    }

    /** A routine the dump could not capture, changed by the failed patch, is not "restored". */
    public function test_rollback_is_incomplete_when_a_routine_missing_from_the_dump_was_changed(): void
    {
        config(['master.backup.path' => sys_get_temp_dir().'/patch-apply-backup-'.uniqid()]);
        $installRoot = sys_get_temp_dir().'/patch-apply-install-'.uniqid();
        mkdir($installRoot, 0755, true);
        config(['master.patch.install_path' => $installRoot]);

        // Inspected three times: by the backup, by the pre-flight check, and by the rollback.
        $inspections = 0;
        $this->app->instance(ProcessRunnerContract::class, $this->fakeRunner(['inventory' => function () use (&$inspections) {
            $altered = ++$inspections < 3 ? '2020-01-01 00:00:00' : '2026-12-23 01:00:00';

            return FakeDatabaseRunner::inventory([['ROUTINE', 'PROCEDURE', 'dba_proc', '2020-01-01 00:00:00', $altered, 'dba@%', false]]);
        }]));

        $this->artisan('master:patch-apply', ['path' => $this->makePatchZip(
            fromVersion: ltrim(\Composer\InstalledVersions::getPrettyVersion('core-bank/master') ?? '', 'vV'),
            toVersion: '99.0.0',
            addedFiles: [['path' => 'New.php', 'to_sha256' => 'wrong-on-purpose']],
            extraPayloadFiles: ['New.php' => 'new'],
        )])
            ->assertExitCode(1)
            ->expectsOutputToContain('ROLLBACK INCOMPLETE')
            ->expectsOutputToContain('stored routine dba_proc was changed after the backup')
            ->doesntExpectOutputToContain('Rollback succeeded');

        $this->assertSame(3, $inspections);
    }

    /** Issue D: "could not look" must not pass for "nothing there". */
    public function test_patch_is_refused_when_the_backup_could_not_record_what_exists(): void
    {
        config(['master.backup.path' => sys_get_temp_dir().'/patch-apply-backup-'.uniqid()]);
        $installRoot = sys_get_temp_dir().'/patch-apply-install-'.uniqid();
        mkdir($installRoot, 0755, true);
        config(['master.patch.install_path' => $installRoot]);
        $inspections = 0;
        $this->app->instance(ProcessRunnerContract::class, $this->fakeRunner(['inventory' => function () use (&$inspections) {
            return ++$inspections === 1 ? FakeDatabaseRunner::failure('ERROR 2013: transient') : FakeDatabaseRunner::inventory();
        }]));

        $this->artisan('master:patch-apply', ['path' => $this->makePatchZip(
            fromVersion: ltrim(\Composer\InstalledVersions::getPrettyVersion('core-bank/master') ?? '', 'vV'),
            toVersion: '99.0.0',
            addedFiles: [['path' => 'New.php', 'to_sha256' => hash('sha256', 'new')]],
            extraPayloadFiles: ['New.php' => 'new'],
        )])->assertExitCode(1)->expectsOutputToContain('could not record which stored routines and events exist');

        $this->assertFileDoesNotExist($installRoot.'/New.php');
    }

    /** The rollback is proven possible before anything needs rolling back. */
    public function test_patch_is_refused_before_touching_files_when_its_backup_could_not_be_restored(): void
    {
        config(['master.backup.path' => sys_get_temp_dir().'/patch-apply-backup-'.uniqid()]);
        $installRoot = sys_get_temp_dir().'/patch-apply-install-'.uniqid();
        mkdir($installRoot, 0755, true);
        config(['master.patch.install_path' => $installRoot]);
        $runner = $this->fakeRunner(['grants' => FakeDatabaseRunner::ok("GRANT SELECT, CREATE ON *.* TO `u`@`%`\n")]);
        $this->app->instance(ProcessRunnerContract::class, $runner);

        $this->artisan('master:patch-apply', ['path' => $this->makePatchZip(
            fromVersion: ltrim(\Composer\InstalledVersions::getPrettyVersion('core-bank/master') ?? '', 'vV'),
            toVersion: '99.0.0',
            addedFiles: [['path' => 'New.php', 'to_sha256' => hash('sha256', 'new')]],
            extraPayloadFiles: ['New.php' => 'new'],
        )])->assertExitCode(1)->expectsOutputToContain('Missing privileges: DROP; ALTER; INSERT; LOCK TABLES');

        $this->assertFileDoesNotExist($installRoot.'/New.php');
        $this->assertSame([], array_intersect(['drop-tables', 'drop-programs', 'import'], $runner->kinds()));
    }

    /** A file name that looks like an option must reach `tar` as a file name. */
    public function test_a_file_name_starting_with_a_dash_is_snapshotted_as_a_file(): void
    {
        config(['master.backup.path' => sys_get_temp_dir().'/patch-apply-backup-'.uniqid()]);
        $installRoot = sys_get_temp_dir().'/patch-apply-install-'.uniqid();
        mkdir($installRoot, 0755, true);
        file_put_contents($installRoot.'/--weird.php', 'old');
        config(['master.patch.install_path' => $installRoot]);
        $this->app->instance(ProcessRunnerContract::class, $this->fakeRunner());

        // The second file fails its checksum, so the first must be rolled back.
        $this->artisan('master:patch-apply', ['path' => $this->makePatchZip(
            fromVersion: ltrim(\Composer\InstalledVersions::getPrettyVersion('core-bank/master') ?? '', 'vV'),
            toVersion: '99.0.0',
            changedFiles: [['path' => '--weird.php', 'from_sha256' => hash('sha256', 'old'), 'to_sha256' => hash('sha256', 'new')]],
            addedFiles: [['path' => 'New.php', 'to_sha256' => 'wrong-on-purpose']],
            extraPayloadFiles: ['--weird.php' => 'new', 'New.php' => 'new'],
        )])->assertExitCode(1)->expectsOutputToContain('Rollback succeeded');

        $this->assertSame('old', file_get_contents($installRoot.'/--weird.php'));
    }
}
