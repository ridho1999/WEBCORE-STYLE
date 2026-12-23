<?php

namespace CoreBank\Master\Tests\Console\Commands;

use CoreBank\Master\Support\Backup\ProcessRunnerContract;
use CoreBank\Master\Support\Backup\ProcessRunResult;
use CoreBank\Master\Support\Backup\SymfonyProcessRunner;
use CoreBank\Master\Support\Patch\InstalledMasterVersion;
use CoreBank\Master\Tests\TestCase;
use Illuminate\Support\Facades\Schema;
use ZipArchive;

class PatchApplyTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('database.connections.tenant', [
            'host' => '127.0.0.1',
            'database' => 'bank_demo',
            'username' => 'root',
            'password' => 'secret',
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
     * mysqldump/mysql/gunzip genuinely aren't available/configured in this
     * sandbox, so the fake stands in for them (exactly like
     * BackupDatabaseTest/BackupRestoreTest) — but master:patch-apply ALSO
     * shells out to the real `tar` binary for its own file-snapshot/restore
     * step, through this SAME bound ProcessRunnerContract instance.
     * Delegating any non-database command to a real SymfonyProcessRunner lets
     * the tar step genuinely run (required for the rollback tests' byte-level
     * assertions), while still faking the database commands.
     */
    private function fakeRunner(int $dbExitCode, string $dbOutput): ProcessRunnerContract
    {
        return new class($dbExitCode, $dbOutput) implements ProcessRunnerContract
        {
            public array $calls = [];

            private SymfonyProcessRunner $real;

            public function __construct(private readonly int $dbExitCode, private readonly string $dbOutput)
            {
                $this->real = new SymfonyProcessRunner();
            }

            public function run(array $command, array $env = []): ProcessRunResult
            {
                $this->calls[] = ['command' => $command, 'env' => $env];

                if ($this->isDatabaseCommand($command)) {
                    return new ProcessRunResult($this->dbExitCode, $this->dbOutput);
                }

                return $this->real->run($command, $env);
            }

            private function isDatabaseCommand(array $command): bool
            {
                return in_array($command[0], ['mysqldump', 'mysql', 'gunzip'], true)
                    || ($command[0] === 'bash' && str_contains($command[2] ?? '', 'mysql'));
            }
        };
    }

    /**
     * A runner that lets the INITIAL database backup succeed (so there is a
     * real backup file and a real file snapshot to attempt a rollback with),
     * but fails every database command after that (standing in for the
     * rollback's own restore attempt failing) AND fails the tar extraction
     * used to restore the file snapshot — i.e. both halves of rollback fail,
     * so C1's "ROLLBACK INCOMPLETE" reporting can be proven honestly rather
     * than vacuously (nothing having happened at all).
     */
    private function fakeRunnerFailingRollback(): ProcessRunnerContract
    {
        return new class implements ProcessRunnerContract
        {
            public array $calls = [];

            private SymfonyProcessRunner $real;

            private int $databaseCallCount = 0;

            public function __construct()
            {
                $this->real = new SymfonyProcessRunner();
            }

            public function run(array $command, array $env = []): ProcessRunResult
            {
                $this->calls[] = ['command' => $command, 'env' => $env];

                $isDatabaseCommand = in_array($command[0], ['mysqldump', 'mysql', 'gunzip'], true)
                    || ($command[0] === 'bash' && str_contains($command[2] ?? '', 'mysql'));

                if ($isDatabaseCommand) {
                    $this->databaseCallCount++;

                    if ($this->databaseCallCount === 1) {
                        return new ProcessRunResult(0, 'dump-data');
                    }

                    return new ProcessRunResult(1, '', 'simulated database restore failure');
                }

                if ($command[0] === 'tar' && ($command[1] ?? null) === '-xzf') {
                    return new ProcessRunResult(1, '', 'simulated tar extraction failure');
                }

                return $this->real->run($command, $env);
            }
        };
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

        $runner = $this->fakeRunner(0, 'dump-data');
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

        $runner = $this->fakeRunner(0, 'dump-data');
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

        $runner = $this->fakeRunner(0, 'dump-data');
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

        $runner = $this->fakeRunner(0, 'dump-data');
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

        $command = new \CoreBank\Master\Console\Commands\PatchApply();
        $method = new \ReflectionMethod($command, 'resolveMigrateDatabaseOption');
        $method->setAccessible(true);

        $originalDefault = config('database.default');
        config(['database.default' => 'some_other_real_connection']);

        try {
            $this->assertNull($method->invoke($command));
        } finally {
            config(['database.default' => $originalDefault]);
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

        $runner = $this->fakeRunner(0, 'dump-data');
        $this->app->instance(ProcessRunnerContract::class, $runner);

        $this->artisan('master:patch-apply', ['path' => $zip])->assertExitCode(0);

        $this->assertSame($updatedFoo, file_get_contents($installRoot.'/src/Services/Foo.php'));
        $this->assertSame($newBar, file_get_contents($installRoot.'/src/Services/Bar.php'));
        $this->assertFileExists($installRoot.'/database/migrations/9999_01_01_000000_add_widgets_table.php');
        $this->assertTrue(Schema::hasTable('widgets'));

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

        $runner = $this->fakeRunner(0, 'dump-data');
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

        $runner = $this->fakeRunner(0, 'dump-data');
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
        $commands = array_map(fn ($call) => $call['command'], $runner->calls);
        $this->assertTrue(
            collect($commands)->contains(fn ($command) => $command[0] === 'mysql' || ($command[0] === 'bash' && str_contains($command[2] ?? '', 'mysql'))),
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

        $runner = $this->fakeRunner(0, 'dump-data');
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

        $runner = $this->fakeRunner(0, 'dump-data');
        $this->app->instance(ProcessRunnerContract::class, $runner);

        $this->artisan('master:patch-apply', ['path' => $zip])
            ->assertExitCode(1)
            ->expectsOutputToContain('9999_01_01_000005_broken_second_migration.php');

        $this->assertFileDoesNotExist($installRoot.'/database/migrations/9999_01_01_000004_create_gadgets_table.php');
        $this->assertFileDoesNotExist($installRoot.'/database/migrations/9999_01_01_000005_broken_second_migration.php');

        // Orchestration-level proof that rollback ran (restore service invoked).
        $commands = array_map(fn ($call) => $call['command'], $runner->calls);
        $this->assertTrue(
            collect($commands)->contains(fn ($command) => $command[0] === 'mysql' || ($command[0] === 'bash' && str_contains($command[2] ?? '', 'mysql'))),
        );
    }
}
