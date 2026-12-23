<?php

namespace CoreBank\Master\Tests\Console\Commands;

use CoreBank\Master\Support\Backup\ProcessRunnerContract;
use CoreBank\Master\Support\Backup\ProcessRunResult;
use CoreBank\Master\Tests\TestCase;
use Illuminate\Support\Facades\Log;

class BackupRestoreTest extends TestCase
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

    /**
     * A runner that returns a different, pre-built ProcessRunResult for each
     * successive run() call (in order, falling back to the last given result
     * for any extra call) — needed to simulate e.g. "gunzip -t succeeds but
     * the restore pipe fails", where a single constant-result fake can't
     * distinguish between the two calls.
     */
    private function fakeRunnerQueue(array $results): ProcessRunnerContract
    {
        return new class($results) implements ProcessRunnerContract
        {
            public array $lastCommand = [];

            public array $lastEnv = [];

            public array $calls = [];

            private int $index = 0;

            public function __construct(private readonly array $results) {}

            public function run(array $command, array $env = []): ProcessRunResult
            {
                $this->lastCommand = $command;
                $this->lastEnv = $env;
                $this->calls[] = ['command' => $command, 'env' => $env];

                $result = $this->results[$this->index] ?? end($this->results);
                $this->index++;

                return $result;
            }
        };
    }

    public function test_restores_a_valid_backup_file_from_the_configured_backup_directory(): void
    {
        $dir = sys_get_temp_dir().'/backup-restore-test-'.uniqid();
        config(['master.backup.path' => $dir]);
        mkdir($dir, 0755, true);
        file_put_contents($dir.'/demo-20261223.sql.gz', gzencode('SELECT 1;'));

        $runner = $this->fakeRunner(0, '');
        $this->app->instance(ProcessRunnerContract::class, $runner);

        $this->artisan('master:backup-restore', ['file' => 'demo-20261223.sql.gz'])->assertExitCode(0);

        // Invoked through a shell so the decompressed dump can be piped into
        // the mysql client; the shell string carries the gunzip/mysql
        // invocation and the tenant connection's non-secret details.
        $this->assertSame('bash', $runner->lastCommand[0]);
        $this->assertSame('-c', $runner->lastCommand[1]);
        $shell = $runner->lastCommand[2];
        $this->assertStringContainsString('gunzip -c', $shell);
        $this->assertStringContainsString(realpath($dir.'/demo-20261223.sql.gz'), $shell);
        $this->assertStringContainsString('--host', $shell);
        $this->assertStringContainsString('127.0.0.1', $shell);
        $this->assertStringContainsString('--user', $shell);
        $this->assertStringContainsString('root', $shell);
        $this->assertStringContainsString('bank_demo', $shell);

        // Password must travel via the MYSQL_PWD env var, never as a CLI
        // argument (which would be visible to any other process via `ps`).
        $this->assertSame('secret', $runner->lastEnv['MYSQL_PWD']);
        $this->assertStringNotContainsString('secret', $shell);
    }

    public function test_fails_when_the_mysql_restore_process_fails(): void
    {
        $dir = sys_get_temp_dir().'/backup-restore-test-'.uniqid();
        config(['master.backup.path' => $dir]);
        mkdir($dir, 0755, true);
        file_put_contents($dir.'/demo-20261223.sql.gz', gzencode('SELECT 1;'));

        // Integrity check (1st call), SHOW TABLES (2nd), DROP TABLE (3rd) all
        // succeed; the restore pipe (4th call) fails — a constant-result fake
        // can't distinguish the calls, so this uses the queue variant to
        // exercise the restore-pipe-failure path specifically.
        $runner = $this->fakeRunnerQueue([
            new ProcessRunResult(0, ''),
            new ProcessRunResult(0, "widgets\n"),
            new ProcessRunResult(0, ''),
            new ProcessRunResult(1, ''),
        ]);
        $this->app->instance(ProcessRunnerContract::class, $runner);

        $this->artisan('master:backup-restore', ['file' => 'demo-20261223.sql.gz'])->assertExitCode(1);

        $this->assertCount(4, $runner->calls);
    }

    public function test_drops_every_existing_table_before_importing_the_dump(): void
    {
        $dir = sys_get_temp_dir().'/backup-restore-test-'.uniqid();
        config(['master.backup.path' => $dir]);
        mkdir($dir, 0755, true);
        file_put_contents($dir.'/demo-20261223.sql.gz', gzencode('SELECT 1;'));

        $runner = $this->fakeRunnerQueue([
            new ProcessRunResult(0, ''), // gunzip -t
            new ProcessRunResult(0, "widgets\nmerchants\n"), // SHOW TABLES
            new ProcessRunResult(0, ''), // DROP TABLE
            new ProcessRunResult(0, ''), // restore pipe
        ]);
        $this->app->instance(ProcessRunnerContract::class, $runner);

        $this->artisan('master:backup-restore', ['file' => 'demo-20261223.sql.gz'])->assertExitCode(0);

        $this->assertCount(4, $runner->calls);
        $this->assertContains('SHOW FULL TABLES', $runner->calls[1]['command']);
        $dropCommand = $runner->calls[2]['command'];
        // Command shape is [...mysqlCommand, '--execute', $dropStatement, $database]
        // — the drop statement is the second-to-last element, not the last
        // (which is the trailing database name).
        $dropStatement = $dropCommand[count($dropCommand) - 2];
        $this->assertStringContainsString('DROP TABLE', $dropStatement);
        $this->assertStringContainsString('`widgets`', $dropStatement);
        $this->assertStringContainsString('`merchants`', $dropStatement);
        $this->assertStringContainsString('FOREIGN_KEY_CHECKS=0', $dropStatement);
    }

    public function test_drops_views_as_well_as_tables_before_restoring(): void
    {
        // N2: SHOW FULL TABLES distinguishes base tables from views via a
        // second, tab-separated column — a view left behind by a
        // since-rolled-back migration would otherwise survive restore and
        // block a later, corrected patch from recreating it.
        $dir = sys_get_temp_dir().'/backup-restore-test-'.uniqid();
        config(['master.backup.path' => $dir]);
        mkdir($dir, 0755, true);
        file_put_contents($dir.'/demo-20261223.sql.gz', gzencode('SELECT 1;'));

        $runner = $this->fakeRunnerQueue([
            new ProcessRunResult(0, ''), // gunzip -t
            new ProcessRunResult(0, "widgets\tBASE TABLE\nactive_widgets\tVIEW\n"), // SHOW FULL TABLES
            new ProcessRunResult(0, ''), // DROP
            new ProcessRunResult(0, ''), // restore pipe
        ]);
        $this->app->instance(ProcessRunnerContract::class, $runner);

        $this->artisan('master:backup-restore', ['file' => 'demo-20261223.sql.gz'])->assertExitCode(0);

        $this->assertCount(4, $runner->calls);
        $dropCommand = $runner->calls[2]['command'];
        $dropStatement = $dropCommand[count($dropCommand) - 2];
        $this->assertStringContainsString('DROP VIEW IF EXISTS', $dropStatement);
        $this->assertStringContainsString('`active_widgets`', $dropStatement);
        $this->assertStringContainsString('DROP TABLE IF EXISTS', $dropStatement);
        $this->assertStringContainsString('`widgets`', $dropStatement);
        // The view must not be dropped via DROP TABLE, nor the table via DROP VIEW.
        $this->assertStringNotContainsString('DROP TABLE IF EXISTS `active_widgets`', $dropStatement);
        $this->assertStringNotContainsString('DROP VIEW IF EXISTS `widgets`', $dropStatement);
    }

    public function test_refuses_to_restore_a_file_snapshot_tar_gz_instead_of_a_database_dump(): void
    {
        // N3 (regression): master:backup-restore must not drop every table
        // and then fail importing a PatchApply file-snapshot tar.gz (or any
        // other non-dump archive) that happens to live in the same backup
        // directory and also happens to pass `gunzip -t`.
        $dir = sys_get_temp_dir().'/backup-restore-test-'.uniqid();
        config(['master.backup.path' => $dir]);
        mkdir($dir, 0755, true);
        file_put_contents($dir.'/patch-file-snapshot-2026_12_23_000000.tar.gz', gzencode('not actually a sql dump'));

        $runner = $this->fakeRunner(0, '');
        $this->app->instance(ProcessRunnerContract::class, $runner);

        $this->artisan('master:backup-restore', ['file' => 'patch-file-snapshot-2026_12_23_000000.tar.gz'])
            ->assertExitCode(1)
            ->expectsOutputToContain('expected a database dump');

        // Rejected before touching the database at all — not even the
        // integrity check (which a gzip stream would pass) ran.
        $this->assertSame([], $runner->calls);
    }

    public function test_refuses_to_restore_a_file_that_does_not_end_in_sql_gz(): void
    {
        $dir = sys_get_temp_dir().'/backup-restore-test-'.uniqid();
        config(['master.backup.path' => $dir]);
        mkdir($dir, 0755, true);
        file_put_contents($dir.'/something.tar.gz', gzencode('SELECT 1;'));

        $runner = $this->fakeRunner(0, '');
        $this->app->instance(ProcessRunnerContract::class, $runner);

        $this->artisan('master:backup-restore', ['file' => 'something.tar.gz'])->assertExitCode(1);

        $this->assertSame([], $runner->calls);
    }

    public function test_skips_the_drop_step_when_no_tables_currently_exist(): void
    {
        $dir = sys_get_temp_dir().'/backup-restore-test-'.uniqid();
        config(['master.backup.path' => $dir]);
        mkdir($dir, 0755, true);
        file_put_contents($dir.'/demo-20261223.sql.gz', gzencode('SELECT 1;'));

        $runner = $this->fakeRunnerQueue([
            new ProcessRunResult(0, ''), // gunzip -t
            new ProcessRunResult(0, ''), // SHOW TABLES: empty output
            new ProcessRunResult(0, ''), // restore pipe
        ]);
        $this->app->instance(ProcessRunnerContract::class, $runner);

        $this->artisan('master:backup-restore', ['file' => 'demo-20261223.sql.gz'])->assertExitCode(0);

        // No DROP TABLE call was made at all — only integrity, SHOW TABLES, and the restore pipe.
        $this->assertCount(3, $runner->calls);
    }

    public function test_fails_when_enumerating_existing_tables_fails(): void
    {
        $dir = sys_get_temp_dir().'/backup-restore-test-'.uniqid();
        config(['master.backup.path' => $dir]);
        mkdir($dir, 0755, true);
        file_put_contents($dir.'/demo-20261223.sql.gz', gzencode('SELECT 1;'));

        $runner = $this->fakeRunnerQueue([
            new ProcessRunResult(0, ''), // gunzip -t
            new ProcessRunResult(1, '', 'ERROR 2002'), // SHOW TABLES fails
        ]);
        $this->app->instance(ProcessRunnerContract::class, $runner);

        $this->artisan('master:backup-restore', ['file' => 'demo-20261223.sql.gz'])->assertExitCode(1);

        // The restore pipe must never run once table enumeration has failed.
        $this->assertCount(2, $runner->calls);
    }

    public function test_rejects_a_filename_that_escapes_the_backup_directory(): void
    {
        $dir = sys_get_temp_dir().'/backup-restore-test-'.uniqid();
        config(['master.backup.path' => $dir]);
        mkdir($dir, 0755, true);

        $this->app->instance(ProcessRunnerContract::class, $this->fakeRunner(0, ''));

        $this->artisan('master:backup-restore', ['file' => '../../etc/passwd'])->assertExitCode(1);
    }

    public function test_rejects_a_filename_that_looks_like_a_sibling_directory_sharing_a_prefix(): void
    {
        // Review Focus: a naive string-prefix check on realpath() results
        // without a trailing separator would let "/backups-evil" false-pass
        // against a configured "/backups" directory.
        $base = sys_get_temp_dir().'/backup-restore-test-'.uniqid();
        $dir = $base.'-backups';
        $evilDir = $base.'-backups-evil';
        mkdir($dir, 0755, true);
        mkdir($evilDir, 0755, true);
        file_put_contents($evilDir.'/secret.sql.gz', gzencode('SELECT 1;'));

        config(['master.backup.path' => $dir]);
        $this->app->instance(ProcessRunnerContract::class, $this->fakeRunner(0, ''));

        $this->artisan('master:backup-restore', ['file' => '../'.basename($evilDir).'/secret.sql.gz'])->assertExitCode(1);
    }

    public function test_rejects_a_filename_that_does_not_exist_in_the_backup_directory(): void
    {
        $dir = sys_get_temp_dir().'/backup-restore-test-'.uniqid();
        config(['master.backup.path' => $dir]);
        mkdir($dir, 0755, true);

        $this->app->instance(ProcessRunnerContract::class, $this->fakeRunner(0, ''));

        $this->artisan('master:backup-restore', ['file' => 'does-not-exist.sql.gz'])->assertExitCode(1);
    }

    public function test_fails_without_attempting_the_restore_pipe_when_the_backup_file_fails_gzip_integrity_check(): void
    {
        $dir = sys_get_temp_dir().'/backup-restore-test-'.uniqid();
        config(['master.backup.path' => $dir]);
        mkdir($dir, 0755, true);
        // Not a real gzip stream at all — stands in for a truncated/corrupt file.
        file_put_contents($dir.'/corrupt.sql.gz', 'definitely not a gzip stream');

        $runner = $this->fakeRunnerQueue([
            new ProcessRunResult(1, '', 'gzip: corrupt.sql.gz: not in gzip format'),
        ]);
        $this->app->instance(ProcessRunnerContract::class, $runner);

        $this->artisan('master:backup-restore', ['file' => 'corrupt.sql.gz'])->assertExitCode(1);

        // Only the integrity check ran — the restore pipe must never be attempted
        // once the file has already failed its integrity check.
        $this->assertCount(1, $runner->calls);
        $this->assertSame('gunzip', $runner->calls[0]['command'][0]);
        $this->assertSame('-t', $runner->calls[0]['command'][1]);
    }

    public function test_includes_a_configured_tenant_port_in_the_restore_command(): void
    {
        $dir = sys_get_temp_dir().'/backup-restore-test-'.uniqid();
        config(['master.backup.path' => $dir]);
        config(['database.connections.tenant' => [
            'host' => '127.0.0.1',
            'port' => 3307,
            'database' => 'bank_demo',
            'username' => 'root',
            'password' => 'secret',
        ]]);
        mkdir($dir, 0755, true);
        file_put_contents($dir.'/demo-20261223.sql.gz', gzencode('SELECT 1;'));

        $runner = $this->fakeRunner(0, '');
        $this->app->instance(ProcessRunnerContract::class, $runner);

        $this->artisan('master:backup-restore', ['file' => 'demo-20261223.sql.gz'])->assertExitCode(0);

        $shell = $runner->lastCommand[2];
        $this->assertStringContainsString('--port', $shell);
        $this->assertStringContainsString('3307', $shell);
    }

    public function test_uses_a_configured_unix_socket_instead_of_host_and_port_in_the_restore_command(): void
    {
        $dir = sys_get_temp_dir().'/backup-restore-test-'.uniqid();
        config(['master.backup.path' => $dir]);
        config(['database.connections.tenant' => [
            'unix_socket' => '/tmp/tenant-mysql.sock',
            'database' => 'bank_demo',
            'username' => 'root',
            'password' => 'secret',
        ]]);
        mkdir($dir, 0755, true);
        file_put_contents($dir.'/demo-20261223.sql.gz', gzencode('SELECT 1;'));

        $runner = $this->fakeRunner(0, '');
        $this->app->instance(ProcessRunnerContract::class, $runner);

        $this->artisan('master:backup-restore', ['file' => 'demo-20261223.sql.gz'])->assertExitCode(0);

        $shell = $runner->lastCommand[2];
        $this->assertStringContainsString('--socket', $shell);
        $this->assertStringContainsString('/tmp/tenant-mysql.sock', $shell);
        $this->assertStringNotContainsString('--host', $shell);
        $this->assertStringNotContainsString('--port', $shell);
    }

    public function test_fails_with_no_process_run_when_the_tenant_connection_is_not_configured(): void
    {
        $dir = sys_get_temp_dir().'/backup-restore-test-'.uniqid();
        config(['master.backup.path' => $dir]);
        config(['database.connections.tenant' => null]);
        mkdir($dir, 0755, true);
        file_put_contents($dir.'/demo-20261223.sql.gz', gzencode('SELECT 1;'));

        $runner = $this->fakeRunner(0, '');
        $this->app->instance(ProcessRunnerContract::class, $runner);

        $this->artisan('master:backup-restore', ['file' => 'demo-20261223.sql.gz'])->assertExitCode(1);

        $this->assertSame([], $runner->calls);
    }

    public function test_fails_without_running_any_process_when_another_operation_already_holds_the_lock(): void
    {
        $dir = sys_get_temp_dir().'/backup-restore-test-'.uniqid();
        config(['master.backup.path' => $dir]);
        mkdir($dir, 0755, true);
        file_put_contents($dir.'/demo-20261223.sql.gz', gzencode('SELECT 1;'));

        $lock = fopen($dir.'/.lock', 'c');
        flock($lock, LOCK_EX);

        $runner = $this->fakeRunner(0, '');
        $this->app->instance(ProcessRunnerContract::class, $runner);

        $this->artisan('master:backup-restore', ['file' => 'demo-20261223.sql.gz'])->assertExitCode(1);

        $this->assertSame([], $runner->calls);

        flock($lock, LOCK_UN);
        fclose($lock);
    }

    public function test_logs_an_error_when_the_restore_pipe_fails(): void
    {
        $dir = sys_get_temp_dir().'/backup-restore-test-'.uniqid();
        config(['master.backup.path' => $dir]);
        mkdir($dir, 0755, true);
        file_put_contents($dir.'/demo-20261223.sql.gz', gzencode('SELECT 1;'));

        $runner = $this->fakeRunnerQueue([
            new ProcessRunResult(0, ''),
            new ProcessRunResult(0, "widgets\n"),
            new ProcessRunResult(0, ''),
            new ProcessRunResult(1, '', 'ERROR 1045 (28000): Access denied'),
        ]);
        $this->app->instance(ProcessRunnerContract::class, $runner);
        Log::shouldReceive('error')->once();

        $this->artisan('master:backup-restore', ['file' => 'demo-20261223.sql.gz'])->assertExitCode(1);
    }
}
