<?php

namespace CoreBank\Master\Tests\Console\Commands;

use CoreBank\Master\Support\Backup\ProcessRunnerContract;
use CoreBank\Master\Support\Backup\ProcessRunResult;
use CoreBank\Master\Tests\TestCase;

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

            public function __construct(private readonly int $exitCode, private readonly string $output) {}

            public function run(array $command, array $env = []): ProcessRunResult
            {
                $this->lastCommand = $command;
                $this->lastEnv = $env;

                return new ProcessRunResult($this->exitCode, $this->output);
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

        $this->app->instance(ProcessRunnerContract::class, $this->fakeRunner(1, ''));

        $this->artisan('master:backup-restore', ['file' => 'demo-20261223.sql.gz'])->assertExitCode(1);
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
}
