<?php

namespace CoreBank\Master\Tests\Console\Commands;

use CoreBank\Master\Support\Backup\ProcessRunnerContract;
use CoreBank\Master\Support\Backup\ProcessRunResult;
use CoreBank\Master\Support\Backup\SymfonyProcessRunner;
use CoreBank\Master\Tests\TestCase;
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
     * mysqldump genuinely isn't available/configured in this sandbox, so the
     * fake stands in for it (exactly like BackupDatabaseTest/BackupRestoreTest)
     * — but master:patch-apply ALSO shells out to the real `tar` binary for its
     * own file-snapshot/restore step, through this SAME bound
     * ProcessRunnerContract instance. Delegating any non-mysqldump/mysql
     * command to a real SymfonyProcessRunner lets the tar step genuinely run
     * (required for the rollback test to assert real byte content), while
     * still faking the database commands.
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

                if (in_array($command[0], ['mysqldump', 'mysql', 'gunzip'], true) || ($command[0] === 'bash' && str_contains($command[2] ?? '', 'mysql'))) {
                    return new ProcessRunResult($this->dbExitCode, $this->dbOutput);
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

    public function test_patch_apply_writes_files_and_runs_new_migrations_on_success(): void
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
            changedFiles: [['path' => 'src/Services/Foo.php', 'from_sha256' => hash('sha256', '<?php // original content'), 'to_sha256' => 'irrelevant']],
            addedFiles: [['path' => 'src/Services/Bar.php', 'to_sha256' => 'irrelevant']],
            newMigrations: ['9999_01_01_000000_add_widgets_table.php'],
            extraPayloadFiles: [
                'src/Services/Foo.php' => '<?php // updated content',
                'src/Services/Bar.php' => '<?php // brand new file',
            ],
            migrationPayload: [
                '9999_01_01_000000_add_widgets_table.php' => <<<'PHP'
                <?php

                use Illuminate\Database\Migrations\Migration;
                use Illuminate\Database\Schema\Blueprint;
                use Illuminate\Support\Facades\Schema;

                return new class extends Migration
                {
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

        $this->assertSame('<?php // updated content', file_get_contents($installRoot.'/src/Services/Foo.php'));
        $this->assertSame('<?php // brand new file', file_get_contents($installRoot.'/src/Services/Bar.php'));
        $this->assertFileExists($installRoot.'/database/migrations/9999_01_01_000000_add_widgets_table.php');
        $this->assertTrue(\Illuminate\Support\Facades\Schema::hasTable('widgets'));

        // Lock released after a successful run: we must be able to immediately
        // acquire it ourselves without blocking.
        $probe = fopen(rtrim(config('master.backup.path'), '/').'/.lock', 'c');
        $this->assertTrue(flock($probe, LOCK_EX | LOCK_NB));
        flock($probe, LOCK_UN);
        fclose($probe);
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
            changedFiles: [['path' => 'src/Services/Foo.php', 'from_sha256' => hash('sha256', $originalContent), 'to_sha256' => 'irrelevant']],
            newMigrations: ['9999_01_01_000001_broken_migration.php'],
            extraPayloadFiles: [
                'src/Services/Foo.php' => '<?php // this content must never survive a failed apply',
            ],
            migrationPayload: [
                '9999_01_01_000001_broken_migration.php' => <<<'PHP'
                <?php

                use Illuminate\Database\Migrations\Migration;

                return new class extends Migration
                {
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

        $this->artisan('master:patch-apply', ['path' => $zip])->assertExitCode(1);

        // The review-focus assertion: actual file BYTE CONTENT is restored,
        // not merely a non-zero exit code.
        $this->assertSame($originalContent, file_get_contents($installRoot.'/src/Services/Foo.php'));

        // master:backup-restore was invoked as part of rollback.
        $commands = array_map(fn ($call) => $call['command'], $runner->calls);
        $this->assertTrue(
            collect($commands)->contains(fn ($command) => $command[0] === 'mysql' || ($command[0] === 'bash' && str_contains($command[2] ?? '', 'mysql'))),
        );
    }
}
