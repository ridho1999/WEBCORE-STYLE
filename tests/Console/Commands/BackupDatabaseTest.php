<?php

namespace CoreBank\Master\Tests\Console\Commands;

use CoreBank\Master\Support\Backup\ProcessRunnerContract;
use CoreBank\Master\Support\Backup\ProcessRunResult;
use CoreBank\Master\Tests\TestCase;
use Illuminate\Support\Facades\Log;

class BackupDatabaseTest extends TestCase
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

    private function fakeRunner(int $exitCode, string $output): ProcessRunnerContract
    {
        return new class($exitCode, $output) implements ProcessRunnerContract
        {
            public array $lastCommand = [];

            public array $lastEnv = [];

            public array $calls = [];

            public function __construct(private readonly int $exitCode, private readonly string $output) {}

            public function run(array $command, array $env = []): ProcessRunResult
            {
                $this->lastCommand = $command;
                $this->lastEnv = $env;
                $this->calls[] = ['command' => $command, 'env' => $env];

                return new ProcessRunResult($this->exitCode, $this->output);
            }
        };
    }

    public function test_runs_mysqldump_with_the_tenant_connections_credentials_and_writes_a_gzipped_file(): void
    {
        config(['master.backup.path' => sys_get_temp_dir().'/backup-test-'.uniqid()]);
        $runner = $this->fakeRunner(0, 'SELECT * FROM demo;');
        $this->app->instance(ProcessRunnerContract::class, $runner);

        $this->artisan('master:backup-database')->assertExitCode(0);

        $this->assertContains('--host', $runner->lastCommand);
        $this->assertContains('127.0.0.1', $runner->lastCommand);
        $this->assertContains('--user', $runner->lastCommand);
        $this->assertContains('root', $runner->lastCommand);
        $this->assertContains('bank_demo', $runner->lastCommand);

        // Password must travel via the MYSQL_PWD env var, never as a CLI
        // argument (which would be visible to any other process via `ps`).
        $this->assertSame('secret', $runner->lastEnv['MYSQL_PWD']);
        $this->assertNotContains('secret', $runner->lastCommand);

        $files = glob(config('master.backup.path').'/*.sql.gz');
        $this->assertCount(1, $files);
        $this->assertGreaterThan(0, filesize($files[0]));
        $this->assertSame('SELECT * FROM demo;', gzdecode(file_get_contents($files[0])));
    }

    public function test_fails_with_a_non_zero_exit_code_and_no_file_left_behind_when_the_dump_process_fails(): void
    {
        config(['master.backup.path' => sys_get_temp_dir().'/backup-test-'.uniqid()]);
        $this->app->instance(ProcessRunnerContract::class, $this->fakeRunner(1, ''));

        $this->artisan('master:backup-database')->assertExitCode(1);

        $this->assertCount(0, glob(config('master.backup.path').'/*.sql.gz') ?: []);
    }

    public function test_fails_and_leaves_no_file_when_the_dump_process_exits_zero_but_output_is_empty(): void
    {
        // The plan's named #1 risk: mysqldump exits 0 (e.g. killed mid-write,
        // or wrong credentials producing nothing) but wrote no real dump.
        // This must be caught even though successful() is true.
        config(['master.backup.path' => sys_get_temp_dir().'/backup-test-'.uniqid()]);
        $this->app->instance(ProcessRunnerContract::class, $this->fakeRunner(0, ''));

        $this->artisan('master:backup-database')->assertExitCode(1);

        $this->assertCount(0, glob(config('master.backup.path').'/*.sql.gz') ?: []);
    }

    public function test_deletes_backup_files_older_than_the_configured_retention_but_keeps_the_new_one(): void
    {
        $dir = sys_get_temp_dir().'/backup-test-'.uniqid();
        config(['master.backup.path' => $dir]);
        $this->app->instance(ProcessRunnerContract::class, $this->fakeRunner(0, 'dump-data'));

        mkdir($dir, 0755, true);
        $old = $dir.'/old.sql.gz';
        touch($old, now()->subDays(45)->timestamp);

        $this->artisan('master:backup-database')->assertExitCode(0);

        $this->assertFileDoesNotExist($old);
        $this->assertCount(1, glob($dir.'/*.sql.gz'));
    }

    public function test_retention_days_configured_as_zero_or_negative_is_floored_to_a_minimum_of_one_day(): void
    {
        $dir = sys_get_temp_dir().'/backup-test-'.uniqid();
        config(['master.backup.path' => $dir, 'master.backup.retention_days' => 0]);
        $this->app->instance(ProcessRunnerContract::class, $this->fakeRunner(0, 'dump-data'));

        mkdir($dir, 0755, true);
        $justWritten = $dir.'/just-now.sql.gz';
        touch($justWritten);

        $this->artisan('master:backup-database')->assertExitCode(0);

        // A file written in the same second as the run must never be the one
        // retention deletes, however the configured value was mis-set.
        $this->assertFileExists($justWritten);
    }

    public function test_includes_single_transaction_and_quick_flags_for_a_consistent_non_locking_dump(): void
    {
        config(['master.backup.path' => sys_get_temp_dir().'/backup-test-'.uniqid()]);
        $runner = $this->fakeRunner(0, 'dump-data');
        $this->app->instance(ProcessRunnerContract::class, $runner);

        $this->artisan('master:backup-database')->assertExitCode(0);

        $this->assertContains('--single-transaction', $runner->lastCommand);
        $this->assertContains('--quick', $runner->lastCommand);
    }

    public function test_includes_a_configured_tenant_port_in_the_mysqldump_command(): void
    {
        config(['master.backup.path' => sys_get_temp_dir().'/backup-test-'.uniqid()]);
        config(['database.connections.tenant' => [
            'host' => '127.0.0.1',
            'port' => 3307,
            'database' => 'bank_demo',
            'username' => 'root',
            'password' => 'secret',
        ]]);
        $runner = $this->fakeRunner(0, 'dump-data');
        $this->app->instance(ProcessRunnerContract::class, $runner);

        $this->artisan('master:backup-database')->assertExitCode(0);

        $this->assertContains('--port', $runner->lastCommand);
        $this->assertContains('3307', $runner->lastCommand);
    }

    public function test_uses_a_configured_unix_socket_instead_of_host_and_port(): void
    {
        config(['master.backup.path' => sys_get_temp_dir().'/backup-test-'.uniqid()]);
        config(['database.connections.tenant' => [
            'unix_socket' => '/tmp/tenant-mysql.sock',
            'database' => 'bank_demo',
            'username' => 'root',
            'password' => 'secret',
        ]]);
        $runner = $this->fakeRunner(0, 'dump-data');
        $this->app->instance(ProcessRunnerContract::class, $runner);

        $this->artisan('master:backup-database')->assertExitCode(0);

        $this->assertContains('--socket', $runner->lastCommand);
        $this->assertContains('/tmp/tenant-mysql.sock', $runner->lastCommand);
        $this->assertNotContains('--host', $runner->lastCommand);
        $this->assertNotContains('--port', $runner->lastCommand);
    }

    public function test_fails_with_no_process_run_when_the_tenant_connection_is_not_configured(): void
    {
        config(['master.backup.path' => sys_get_temp_dir().'/backup-test-'.uniqid()]);
        config(['database.connections.tenant' => null]);
        $runner = $this->fakeRunner(0, 'dump-data');
        $this->app->instance(ProcessRunnerContract::class, $runner);

        $this->artisan('master:backup-database')->assertExitCode(1);

        $this->assertSame([], $runner->calls);
    }

    public function test_fails_with_no_process_run_when_the_tenant_database_name_is_empty(): void
    {
        config(['master.backup.path' => sys_get_temp_dir().'/backup-test-'.uniqid()]);
        config(['database.connections.tenant' => [
            'host' => '127.0.0.1',
            'database' => '',
            'username' => 'root',
            'password' => 'secret',
        ]]);
        $runner = $this->fakeRunner(0, 'dump-data');
        $this->app->instance(ProcessRunnerContract::class, $runner);

        $this->artisan('master:backup-database')->assertExitCode(1);

        $this->assertSame([], $runner->calls);
    }

    public function test_fails_without_running_any_process_when_another_operation_already_holds_the_lock(): void
    {
        $dir = sys_get_temp_dir().'/backup-test-'.uniqid();
        config(['master.backup.path' => $dir]);
        mkdir($dir, 0700, true);

        $lock = fopen($dir.'/.lock', 'c');
        flock($lock, LOCK_EX);

        $runner = $this->fakeRunner(0, 'dump-data');
        $this->app->instance(ProcessRunnerContract::class, $runner);

        $this->artisan('master:backup-database')->assertExitCode(1);

        $this->assertSame([], $runner->calls);

        flock($lock, LOCK_UN);
        fclose($lock);
    }

    public function test_creates_the_backup_directory_and_dump_file_with_restrictive_permissions(): void
    {
        $dir = sys_get_temp_dir().'/backup-test-'.uniqid();
        config(['master.backup.path' => $dir]);
        $this->app->instance(ProcessRunnerContract::class, $this->fakeRunner(0, 'dump-data'));

        $this->artisan('master:backup-database')->assertExitCode(0);

        $this->assertSame(0700, fileperms($dir) & 0777);

        $files = glob($dir.'/*.sql.gz');
        $this->assertCount(1, $files);
        $this->assertSame(0600, fileperms($files[0]) & 0777);
    }

    public function test_logs_an_error_when_mysqldump_fails(): void
    {
        config(['master.backup.path' => sys_get_temp_dir().'/backup-test-'.uniqid()]);
        $this->app->instance(ProcessRunnerContract::class, $this->fakeRunner(1, ''));
        Log::shouldReceive('error')->once();

        $this->artisan('master:backup-database')->assertExitCode(1);
    }
}
