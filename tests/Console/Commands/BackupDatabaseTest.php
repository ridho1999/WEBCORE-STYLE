<?php

namespace CoreBank\Master\Tests\Console\Commands;

use CoreBank\Master\Support\Backup\ProcessRunnerContract;
use CoreBank\Master\Support\Backup\SchemaInventory;
use CoreBank\Master\Tests\Support\Backup\FakeDatabaseRunner;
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

    /** @param  array  $answers  see FakeDatabaseRunner */
    private function fakeRunner(array $answers = []): FakeDatabaseRunner
    {
        $runner = new FakeDatabaseRunner($answers);
        $this->app->instance(ProcessRunnerContract::class, $runner);

        return $runner;
    }

    private function onlyBackupFile(): string
    {
        $files = glob(config('master.backup.path').'/*.sql.gz');
        $this->assertCount(1, $files);

        return $files[0];
    }

    public function test_runs_mysqldump_with_the_tenant_connections_credentials_and_writes_a_gzipped_file(): void
    {
        config(['master.backup.path' => sys_get_temp_dir().'/backup-test-'.uniqid()]);
        $runner = $this->fakeRunner();

        $this->artisan('master:backup-database')->assertExitCode(0);

        $this->assertContains('--host', $runner->call('dump')['command']);
        $this->assertContains('127.0.0.1', $runner->call('dump')['command']);
        $this->assertContains('--user', $runner->call('dump')['command']);
        $this->assertContains('root', $runner->call('dump')['command']);
        $this->assertContains('bank_demo', $runner->call('dump')['command']);

        // Password must travel via the MYSQL_PWD env var, never as a CLI
        // argument (which would be visible to any other process via `ps`).
        $this->assertSame('secret', $runner->call('dump')['env']['MYSQL_PWD']);
        $this->assertNotContains('secret', $runner->call('dump')['command']);

        $this->assertStringEndsWith("\n".FakeDatabaseRunner::DUMP, implode('', gzfile($this->onlyBackupFile())));
    }

    public function test_fails_with_a_non_zero_exit_code_and_no_file_left_behind_when_the_dump_process_fails(): void
    {
        config(['master.backup.path' => sys_get_temp_dir().'/backup-test-'.uniqid()]);
        $this->fakeRunner(['dump' => FakeDatabaseRunner::failure()]);

        $this->artisan('master:backup-database')->assertExitCode(1);

        $this->assertCount(0, glob(config('master.backup.path').'/*.sql.gz') ?: []);
    }

    public function test_fails_and_leaves_no_file_when_the_dump_process_exits_zero_but_output_is_empty(): void
    {
        // The plan's named #1 risk: mysqldump exits 0 (e.g. killed mid-write,
        // or wrong credentials producing nothing) but wrote no real dump.
        // This must be caught even though successful() is true.
        config(['master.backup.path' => sys_get_temp_dir().'/backup-test-'.uniqid()]);
        $this->fakeRunner(['dump' => FakeDatabaseRunner::ok()]);

        $this->artisan('master:backup-database')->assertExitCode(1);

        $this->assertCount(0, glob(config('master.backup.path').'/*.sql.gz') ?: []);
    }

    public function test_deletes_backup_files_older_than_the_configured_retention_but_keeps_the_new_one(): void
    {
        $dir = sys_get_temp_dir().'/backup-test-'.uniqid();
        config(['master.backup.path' => $dir]);
        $this->fakeRunner();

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
        $this->fakeRunner();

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
        $runner = $this->fakeRunner();

        $this->artisan('master:backup-database')->assertExitCode(0);

        $this->assertContains('--single-transaction', $runner->call('dump')['command']);
        $this->assertContains('--quick', $runner->call('dump')['command']);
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
        $runner = $this->fakeRunner();

        $this->artisan('master:backup-database')->assertExitCode(0);

        $this->assertContains('--port', $runner->call('dump')['command']);
        $this->assertContains('3307', $runner->call('dump')['command']);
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
        $runner = $this->fakeRunner();

        $this->artisan('master:backup-database')->assertExitCode(0);

        $this->assertContains('--socket', $runner->call('dump')['command']);
        $this->assertContains('/tmp/tenant-mysql.sock', $runner->call('dump')['command']);
        $this->assertNotContains('--host', $runner->call('dump')['command']);
        $this->assertNotContains('--port', $runner->call('dump')['command']);
    }

    public function test_fails_with_no_process_run_when_the_tenant_connection_is_not_configured(): void
    {
        config(['master.backup.path' => sys_get_temp_dir().'/backup-test-'.uniqid()]);
        config(['database.connections.tenant' => null]);
        $runner = $this->fakeRunner();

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
        $runner = $this->fakeRunner();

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

        $runner = $this->fakeRunner();

        $this->artisan('master:backup-database')->assertExitCode(1);

        $this->assertSame([], $runner->calls);

        flock($lock, LOCK_UN);
        fclose($lock);
    }

    public function test_creates_the_backup_directory_and_dump_file_with_restrictive_permissions(): void
    {
        $dir = sys_get_temp_dir().'/backup-test-'.uniqid();
        config(['master.backup.path' => $dir]);
        $this->fakeRunner();

        $this->artisan('master:backup-database')->assertExitCode(0);

        $this->assertSame(0700, fileperms($dir) & 0777);

        $files = glob($dir.'/*.sql.gz');
        $this->assertCount(1, $files);
        $this->assertSame(0600, fileperms($files[0]) & 0777);
    }

    public function test_logs_an_error_when_mysqldump_fails(): void
    {
        config(['master.backup.path' => sys_get_temp_dir().'/backup-test-'.uniqid()]);
        $this->fakeRunner(['dump' => FakeDatabaseRunner::failure()]);
        Log::shouldReceive('error')->once();

        $this->artisan('master:backup-database')->assertExitCode(1);
    }

    /** A customer row on stdout must reach neither the console nor the log, even when stderr is empty. */
    public function test_never_reports_the_dump_itself_when_mysqldump_fails_without_an_error_message(): void
    {
        config(['master.backup.path' => sys_get_temp_dir().'/backup-test-'.uniqid()]);
        $this->fakeRunner(['dump' => FakeDatabaseRunner::failure('', "INSERT INTO customers VALUES ('LEAKED-CUSTOMER-ROW');")]);
        Log::spy();

        $this->artisan('master:backup-database')
            ->assertExitCode(1)
            ->expectsOutputToContain('no stderr output')
            ->doesntExpectOutputToContain('LEAKED-CUSTOMER-ROW');

        Log::shouldHaveReceived('error')->withArgs(fn (string $message, array $context = []) => str_contains($message, 'no stderr output')
            && ! str_contains($message.json_encode($context), 'LEAKED-CUSTOMER-ROW'));
    }

    public function test_an_error_message_containing_console_tags_is_printed_literally(): void
    {
        config(['master.backup.path' => sys_get_temp_dir().'/backup-test-'.uniqid()]);
        $this->fakeRunner(['dump' => FakeDatabaseRunner::failure('bad </info><error>tag</error>')]);

        $this->artisan('master:backup-database')
            ->assertExitCode(1)
            ->expectsOutputToContain('bad </info><error>tag</error>');
    }

    public function test_keeps_no_file_when_the_dump_lacks_the_completion_marker_restore_requires(): void
    {
        config(['master.backup.path' => sys_get_temp_dir().'/backup-test-'.uniqid()]);
        $this->fakeRunner(['dump' => FakeDatabaseRunner::ok("-- MySQL dump 10.19\nCREATE TABLE cut_o")]);

        $this->artisan('master:backup-database')->assertExitCode(1);

        $this->assertSame([], glob(config('master.backup.path').'/*.sql.gz'));
    }

    public function test_dumps_routines_and_events_and_records_what_existed(): void
    {
        config(['master.backup.path' => sys_get_temp_dir().'/backup-test-'.uniqid()]);
        $runner = $this->fakeRunner(['inventory' => FakeDatabaseRunner::inventory([
            ['ROUTINE', 'PROCEDURE', "odd\n-- name", '2020-01-01 00:00:00', '2020-01-01 00:00:00', 'other@localhost', true],
        ])]);

        $this->artisan('master:backup-database')->assertExitCode(0);

        $command = $runner->call('dump')['command'];
        $this->assertContains('--routines', $command);
        $this->assertContains('--events', $command);
        $inventory = SchemaInventory::fromDumpFile($this->onlyBackupFile());
        $this->assertSame(["odd\n-- name"], array_values(array_column($inventory->objects('ROUTINE'), 'name')));
        $this->assertTrue($inventory->isCaptured('ROUTINE'));
    }

    /** Asking for what the account may not read makes mysqldump, and so every backup, fail. */
    public function test_leaves_out_routines_and_events_the_account_could_not_dump_or_recreate(): void
    {
        $procedure = fn (string $definer, bool $readable) => FakeDatabaseRunner::inventory(
            [['ROUTINE', 'PROCEDURE', 'p', '2020-01-01 00:00:00', '2020-01-01 00:00:00', $definer, $readable]], 'bank@%'
        );
        $onDatabase = fn (string $privileges) => FakeDatabaseRunner::ok("GRANT {$privileges} ON `bank_demo`.* TO `bank`@`%`\n");

        $cases = [
            'body not readable' => [['inventory' => $procedure('dba@%', false)], '--skip-routines', '--events'],
            'foreign definer' => [['inventory' => $procedure('dba@%', true), 'grants' => $onDatabase('ALL PRIVILEGES')], '--skip-routines', '--events'],
            'no ALTER ROUTINE' => [['inventory' => $procedure('bank@%', true), 'grants' => $onDatabase('SELECT, CREATE ROUTINE, EXECUTE')], '--skip-routines', '--events'],
            'own routine' => [['inventory' => $procedure('bank@%', true), 'grants' => $onDatabase('ALL PRIVILEGES')], '--routines', '--events'],
            'no EVENT privilege' => [['events' => FakeDatabaseRunner::failure('ERROR 1044')], '--routines', '--skip-events'],
            'no mysql client' => [['inventory' => fn () => throw new \RuntimeException('mysql: not found')], '--skip-routines', '--skip-events'],
        ];

        foreach ($cases as $case => [$answers, $routines, $events]) {
            config(['master.backup.path' => sys_get_temp_dir().'/backup-test-'.uniqid()]);
            $runner = $this->fakeRunner($answers);

            $this->artisan('master:backup-database')->assertExitCode(0);

            $command = $runner->call('dump')['command'];
            $this->assertContains($routines, $command, $case);
            $this->assertContains($events, $command, $case);
        }
    }

    public function test_dumps_the_database_named_by_the_url(): void
    {
        config(['master.backup.path' => sys_get_temp_dir().'/backup-test-'.uniqid()]);
        config(['database.connections.tenant' => [
            'driver' => 'mysql', 'url' => 'mysql://url_user:url_pass@10.0.0.9:3310/url_database',
            'host' => '127.0.0.1', 'database' => 'bank_demo', 'username' => 'root', 'password' => 'secret',
        ]]);
        $runner = $this->fakeRunner();

        $this->artisan('master:backup-database')->assertExitCode(0);

        $dump = $runner->call('dump');
        $this->assertSame(['--host', '10.0.0.9', '--port', '3310', '--user', 'url_user'], array_slice($dump['command'], 1, 6));
        $this->assertSame('url_database', end($dump['command']));
        $this->assertSame('url_pass', $dump['env']['MYSQL_PWD']);
    }
}
