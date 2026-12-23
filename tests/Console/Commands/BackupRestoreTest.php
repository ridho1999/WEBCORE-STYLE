<?php

namespace CoreBank\Master\Tests\Console\Commands;

use CoreBank\Master\Support\Backup\ProcessRunnerContract;
use CoreBank\Master\Support\Backup\SchemaInventory;
use CoreBank\Master\Tests\Support\Backup\FakeDatabaseRunner;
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

    /** @param  array  $answers  see FakeDatabaseRunner */
    private function fakeRunner(array $answers = []): FakeDatabaseRunner
    {
        $runner = new FakeDatabaseRunner($answers);
        $this->app->instance(ProcessRunnerContract::class, $runner);

        return $runner;
    }

    /** Writes a dump into a fresh backup directory and returns its file name. */
    private function dumpFile(string $contents = FakeDatabaseRunner::DUMP, string $name = 'demo-20261223.sql.gz'): string
    {
        $dir = sys_get_temp_dir().'/backup-restore-test-'.uniqid();
        config(['master.backup.path' => $dir]);
        mkdir($dir, 0755, true);
        file_put_contents($dir.'/'.$name, gzencode($contents));

        return $name;
    }

    private function inventory(array $objects, bool $routinesCaptured = true, bool $eventsCaptured = true): SchemaInventory
    {
        return new SchemaInventory('root@localhost', '2026-12-23 00:00:00', false, false, true, array_map(
            // The fingerprint DatabaseClient computes for FakeDatabaseRunner's row of the same body.
            fn (array $row) => array_combine(
                ['kind', 'type', 'name', 'created', 'altered', 'definer', 'readable', 'fingerprint'],
                [...array_slice($row, 0, 7), hash('sha256', hash('sha256', $row[7] ?? ''))],
            ),
            $objects,
        ), $routinesCaptured, $eventsCaptured);
    }

    private const OLD = '2020-01-01 00:00:00';

    private const NEW = '2026-12-23 01:00:00';

    public function test_restores_a_valid_backup_file_from_the_configured_backup_directory(): void
    {
        $file = $this->dumpFile();
        $runner = $this->fakeRunner();

        $this->artisan('master:backup-restore', ['file' => $file])->assertExitCode(0);

        // Invoked through a shell so the decompressed dump can be piped into
        // the mysql client; the shell string carries the gunzip/mysql
        // invocation and the tenant connection's non-secret details.
        $import = $runner->call('import');
        $this->assertSame($import, end($runner->calls));
        $shell = $import['command'][2];
        $this->assertStringContainsString('gunzip -c', $shell);
        $this->assertStringContainsString(realpath(config('master.backup.path').'/'.$file), $shell);
        $this->assertStringContainsString('--host', $shell);
        $this->assertStringContainsString('127.0.0.1', $shell);
        $this->assertStringContainsString('--user', $shell);
        $this->assertStringContainsString('root', $shell);
        $this->assertStringContainsString('bank_demo', $shell);

        // Password must travel via the MYSQL_PWD env var, never as a CLI
        // argument (which would be visible to any other process via `ps`).
        $this->assertSame('secret', $import['env']['MYSQL_PWD']);
        $this->assertStringNotContainsString('secret', json_encode(array_column($runner->calls, 'command')));
    }

    public function test_fails_when_the_mysql_restore_process_fails(): void
    {
        $file = $this->dumpFile();
        $runner = $this->fakeRunner(['tables' => FakeDatabaseRunner::ok("widgets\n"), 'import' => FakeDatabaseRunner::failure()]);

        $this->artisan('master:backup-restore', ['file' => $file])->assertExitCode(1);

        $this->assertSame(['integrity', 'head', 'tail', 'tables', 'inventory', 'grants', 'contents', 'drop-tables', 'import'], $runner->kinds());
    }

    public function test_drops_every_existing_table_before_importing_the_dump(): void
    {
        $file = $this->dumpFile();
        $runner = $this->fakeRunner(['tables' => FakeDatabaseRunner::ok("widgets\nmerchants\n")]);

        $this->artisan('master:backup-restore', ['file' => $file])->assertExitCode(0);

        $this->assertSame(['drop-tables', 'import'], array_slice($runner->kinds(), -2));
        $statement = $runner->sql('drop-tables');
        $this->assertStringContainsString('DROP TABLE IF EXISTS `widgets`, `merchants`', $statement);
        $this->assertStringContainsString('FOREIGN_KEY_CHECKS=0', $statement);
    }

    public function test_drops_views_as_well_as_tables_before_restoring(): void
    {
        // N2: a view left behind by a since-rolled-back migration would
        // otherwise survive restore and block a corrected patch.
        $file = $this->dumpFile();
        $runner = $this->fakeRunner(['tables' => FakeDatabaseRunner::ok("widgets\tBASE TABLE\nactive_widgets\tVIEW\n")]);

        $this->artisan('master:backup-restore', ['file' => $file])->assertExitCode(0);

        $statement = $runner->sql('drop-tables');
        $this->assertStringContainsString('DROP VIEW IF EXISTS `active_widgets`;', $statement);
        $this->assertStringContainsString('DROP TABLE IF EXISTS `widgets`;', $statement);
    }

    public function test_drops_only_the_routines_and_events_created_after_the_dump(): void
    {
        $old = ['ROUTINE', 'PROCEDURE', 'old_proc', self::OLD, self::OLD, 'root@localhost', true];
        $invisible = ['ROUTINE', 'PROCEDURE', 'invisible_at_dump_time', self::OLD, self::OLD, 'root@localhost', true];
        $replaced = fn (string $changed) => ['ROUTINE', 'PROCEDURE', 'replaced_since', $changed, $changed, 'root@localhost', true];
        $file = $this->dumpFile($this->inventory([$old, $replaced(self::OLD)])->toDumpComment().FakeDatabaseRunner::DUMP);
        $runner = $this->fakeRunner([
            'tables' => FakeDatabaseRunner::ok("widgets\n"),
            'inventory' => FakeDatabaseRunner::inventory([
                $old,
                $invisible,
                $replaced(self::NEW), // the import itself puts the original back
                ['ROUTINE', 'PROCEDURE', 'calc_interest', self::NEW, self::NEW, 'root@localhost', true],
                ['ROUTINE', 'FUNCTION', 'get`total', self::NEW, self::NEW, 'root@localhost', true],
                ['EVENT', '', 'nightly', self::NEW, self::NEW, 'root@localhost', true],
            ]),
        ]);

        $this->artisan('master:backup-restore', ['file' => $file])->assertExitCode(0);

        $this->assertSame(
            'DROP PROCEDURE IF EXISTS `calc_interest`; DROP FUNCTION IF EXISTS `get``total`; DROP EVENT IF EXISTS `nightly`;',
            $runner->sql('drop-programs'),
        );
    }

    public function test_refuses_to_restore_when_decompressed_content_does_not_look_like_a_sql_dump(): void
    {
        $file = $this->dumpFile();
        $runner = $this->fakeRunner(['head' => FakeDatabaseRunner::ok('not sql at all, just some random text')]);

        $this->artisan('master:backup-restore', ['file' => $file])
            ->assertExitCode(1)
            ->expectsOutputToContain('does not look like a SQL dump');

        $this->assertSame(['integrity', 'head'], $runner->kinds());
    }

    public function test_refuses_to_restore_an_empty_decompressed_dump(): void
    {
        $file = $this->dumpFile('');
        $runner = $this->fakeRunner(['head' => FakeDatabaseRunner::ok()]);

        $this->artisan('master:backup-restore', ['file' => $file])
            ->assertExitCode(1)
            ->expectsOutputToContain('does not look like a SQL dump');

        $this->assertSame(['integrity', 'head'], $runner->kinds());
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

        $runner = $this->fakeRunner();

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

        $runner = $this->fakeRunner();

        $this->artisan('master:backup-restore', ['file' => 'something.tar.gz'])->assertExitCode(1);

        $this->assertSame([], $runner->calls);
    }

    public function test_skips_the_drop_step_when_no_tables_currently_exist(): void
    {
        $file = $this->dumpFile();
        $runner = $this->fakeRunner();

        $this->artisan('master:backup-restore', ['file' => $file])->assertExitCode(0);

        $this->assertSame(['integrity', 'head', 'tail', 'tables', 'inventory', 'grants', 'contents', 'import'], $runner->kinds());
    }

    public function test_fails_when_enumerating_existing_tables_fails(): void
    {
        foreach (['tables', 'inventory', 'grants'] as $kind) {
            $file = $this->dumpFile();
            $runner = $this->fakeRunner(['tables' => FakeDatabaseRunner::ok("widgets\n"), $kind => FakeDatabaseRunner::failure('ERROR 2002')]);

            $this->artisan('master:backup-restore', ['file' => $file])->assertExitCode(1);

            // Nothing may be dropped or imported once enumeration has failed.
            $this->assertSame($kind, last($runner->kinds()));
        }
    }

    public function test_rejects_a_filename_that_escapes_the_backup_directory(): void
    {
        $dir = sys_get_temp_dir().'/backup-restore-test-'.uniqid();
        config(['master.backup.path' => $dir]);
        mkdir($dir, 0755, true);

        $this->fakeRunner();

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
        $this->fakeRunner();

        $this->artisan('master:backup-restore', ['file' => '../'.basename($evilDir).'/secret.sql.gz'])->assertExitCode(1);
    }

    public function test_rejects_a_filename_that_does_not_exist_in_the_backup_directory(): void
    {
        $dir = sys_get_temp_dir().'/backup-restore-test-'.uniqid();
        config(['master.backup.path' => $dir]);
        mkdir($dir, 0755, true);

        $this->fakeRunner();

        $this->artisan('master:backup-restore', ['file' => 'does-not-exist.sql.gz'])->assertExitCode(1);
    }

    public function test_fails_without_attempting_the_restore_pipe_when_the_backup_file_fails_gzip_integrity_check(): void
    {
        $dir = sys_get_temp_dir().'/backup-restore-test-'.uniqid();
        config(['master.backup.path' => $dir]);
        mkdir($dir, 0755, true);
        // Not a real gzip stream at all — stands in for a truncated/corrupt file.
        file_put_contents($dir.'/corrupt.sql.gz', 'definitely not a gzip stream');

        $runner = $this->fakeRunner(['integrity' => FakeDatabaseRunner::failure('gzip: corrupt.sql.gz: not in gzip format')]);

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

        $runner = $this->fakeRunner();

        $this->artisan('master:backup-restore', ['file' => 'demo-20261223.sql.gz'])->assertExitCode(0);

        $shell = $runner->call('import')['command'][2];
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

        $runner = $this->fakeRunner();

        $this->artisan('master:backup-restore', ['file' => 'demo-20261223.sql.gz'])->assertExitCode(0);

        $shell = $runner->call('import')['command'][2];
        $this->assertStringContainsString('--socket', $shell);
        $this->assertStringContainsString('/tmp/tenant-mysql.sock', $shell);
        $this->assertStringNotContainsString('--host', $shell);
        $this->assertStringNotContainsString('--port', $shell);
    }

    public function test_bounds_the_restore_mysql_session_with_a_lock_wait_timeout_by_default(): void
    {
        // N6: closes the gap the reviewer demonstrated was cheap to close —
        // a bounded lock_wait_timeout makes a single mysql session in this
        // restore fail cleanly instead of hanging indefinitely on a lock
        // held by some other session.
        $dir = sys_get_temp_dir().'/backup-restore-test-'.uniqid();
        config(['master.backup.path' => $dir]);
        mkdir($dir, 0755, true);
        file_put_contents($dir.'/demo-20261223.sql.gz', gzencode('SELECT 1;'));

        $runner = $this->fakeRunner();

        $this->artisan('master:backup-restore', ['file' => 'demo-20261223.sql.gz'])->assertExitCode(0);

        // Every mysql invocation carries the same --init-command.
        $listCommand = $runner->call('tables')['command'];
        $this->assertContains('--init-command', $listCommand);
        $this->assertContains('SET SESSION lock_wait_timeout=5', $listCommand);
    }

    public function test_bounds_the_restore_mysql_session_with_a_configured_lock_wait_timeout(): void
    {
        $dir = sys_get_temp_dir().'/backup-restore-test-'.uniqid();
        config(['master.backup.path' => $dir]);
        config(['master.backup.lock_wait_timeout' => 2]);
        mkdir($dir, 0755, true);
        file_put_contents($dir.'/demo-20261223.sql.gz', gzencode('SELECT 1;'));

        $runner = $this->fakeRunner();

        $this->artisan('master:backup-restore', ['file' => 'demo-20261223.sql.gz'])->assertExitCode(0);

        $listCommand = $runner->call('tables')['command'];
        $this->assertContains('SET SESSION lock_wait_timeout=2', $listCommand);
    }

    public function test_fails_with_no_process_run_when_the_tenant_connection_is_not_configured(): void
    {
        $dir = sys_get_temp_dir().'/backup-restore-test-'.uniqid();
        config(['master.backup.path' => $dir]);
        config(['database.connections.tenant' => null]);
        mkdir($dir, 0755, true);
        file_put_contents($dir.'/demo-20261223.sql.gz', gzencode('SELECT 1;'));

        $runner = $this->fakeRunner();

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

        $runner = $this->fakeRunner();

        $this->artisan('master:backup-restore', ['file' => 'demo-20261223.sql.gz'])->assertExitCode(1);

        $this->assertSame([], $runner->calls);

        flock($lock, LOCK_UN);
        fclose($lock);
    }

    public function test_logs_an_error_when_the_restore_pipe_fails(): void
    {
        $file = $this->dumpFile();
        $this->fakeRunner(['import' => FakeDatabaseRunner::failure('ERROR 1045 (28000): Access denied')]);
        Log::shouldReceive('error')->once()->withArgs(fn (string $message) => str_contains($message, 'ERROR 1045 (28000): Access denied'));

        $this->artisan('master:backup-restore', ['file' => $file])->assertExitCode(1);
    }

    public function test_refuses_a_dump_without_the_completion_marker_before_touching_the_database(): void
    {
        foreach (["-- MySQL dump 10.19\n", "-- MySQL dump 10.19\nINSERT INTO t VALUES ('-- Dump completed on 2026-12-23');\nCREATE TAB"] as $truncated) {
            $file = $this->dumpFile($truncated);
            $runner = $this->fakeRunner(['tail' => FakeDatabaseRunner::ok($truncated)]);

            $this->artisan('master:backup-restore', ['file' => $file])
                ->assertExitCode(1)
                ->expectsOutputToContain('the dump is incomplete');

            $this->assertSame(['integrity', 'head', 'tail'], $runner->kinds());
        }
    }

    /**
     * Error 1370 used to strike after the tables were already gone. The
     * refusable drop now runs first, so its failure leaves every table alone.
     */
    public function test_a_refused_routine_drop_happens_before_any_table_is_dropped(): void
    {
        $file = $this->dumpFile($this->inventory([])->toDumpComment().FakeDatabaseRunner::DUMP);
        $runner = $this->fakeRunner([
            'tables' => FakeDatabaseRunner::ok("widgets\n"),
            'inventory' => FakeDatabaseRunner::inventory([['ROUTINE', 'PROCEDURE', 'later', self::NEW, self::NEW, 'root@localhost', true]]),
            'drop-programs' => FakeDatabaseRunner::failure('ERROR 1370 (42000): alter routine command denied'),
        ]);

        $this->artisan('master:backup-restore', ['file' => $file])
            ->assertExitCode(1)
            ->expectsOutputToContain('no table or view was dropped');

        $this->assertSame('drop-programs', last($runner->kinds()));
        $this->assertNotContains('drop-tables', $runner->kinds());
    }

    /** DROP PROCEDURE deletes other accounts' EXECUTE privileges, so an unchanged routine must not be dropped. */
    public function test_only_changed_routines_are_taken_from_the_dump(): void
    {
        $routine = fn (string $name, string $body, string $created = self::OLD) => ['ROUTINE', 'PROCEDURE', $name, $created, $created, 'root@localhost', true, $body];
        $file = $this->dumpFile($this->inventory([$routine('same', 'a'), $routine('changed', 'a'), $routine('again', 'a'), $routine('gone', 'a')])->toDumpComment().FakeDatabaseRunner::DUMP);
        $script = null;
        $this->fakeRunner([
            'contents' => FakeDatabaseRunner::ok("CREATE DEFINER=`root`@`localhost` PROCEDURE `same`()\n"),
            'inventory' => FakeDatabaseRunner::inventory([$routine('same', 'a'), $routine('changed', 'b'), $routine('again', 'a', self::NEW)]),
            'import' => function (array $command) use (&$script) {
                preg_match("/sed -E -f '([^']+)'/", $command[2], $match);
                $script = file_get_contents($match[1]);

                return FakeDatabaseRunner::ok();
            },
        ]);

        $this->artisan('master:backup-restore', ['file' => $file])
            ->assertExitCode(0)
            ->expectsOutputToContain('changed, again, gone');

        $this->assertStringContainsString('`same`', $script);
        // `again` has the same body but a newer `created` time: the server
        // dropped and recreated it, so a fingerprint match alone must not
        // leave it alone — it has to come from the dump like `changed` does.
        $this->assertStringNotContainsString('`again`', $script);
        $this->assertStringNotContainsString('`changed`', $script);
        $this->assertStringNotContainsString('`gone`', $script);
        $this->assertSame([], glob(sys_get_temp_dir().'/master-restore-*'));
    }

    /** MariaDB's client echoes the failing INSERT; an access error must stay readable. */
    public function test_a_failed_import_reports_the_server_error_without_customer_rows(): void
    {
        $echo = "--------------\nINSERT INTO customers VALUES ('CUSTOMER')\n--------------\n\n";
        $cases = [
            "ERROR 1062 (23000) at line 9: Duplicate entry 'CUSTOMER' for key 'PRIMARY'" => 'ERROR 1062 (23000) at line 9',
            "ERROR 1064 (42000) at line 9: You have an error near 'CUSTOMER' at line 1" => 'ERROR 1064 (42000) at line 9',
            'ERROR 1044 (42000) at line 9: Access denied to database bank' => 'Access denied to database bank',
            'client killed' => 'withheld',
        ];

        foreach ($cases as $error => $expected) {
            $file = $this->dumpFile();
            $this->fakeRunner(['import' => FakeDatabaseRunner::failure($echo.$error, "stdout CUSTOMER")]);

            $this->artisan('master:backup-restore', ['file' => $file])
                ->assertExitCode(1)
                ->expectsOutputToContain($expected)
                ->doesntExpectOutputToContain('CUSTOMER');
        }
    }

    /** Triggers are invisible without the privilege; "cannot tell" (a role) is refused as well. */
    public function test_refuses_when_trigger_visibility_cannot_be_confirmed(): void
    {
        $others = 'SELECT, INSERT, CREATE, DROP, ALTER, LOCK TABLES';

        foreach (["GRANT {$others} ON `bank_demo`.* TO `u`@`%`", "GRANT {$others} ON `bank_demo`.* TO `u`@`%`\nGRANT `role`@`%` TO `u`@`%`"] as $grants) {
            $file = $this->dumpFile();
            $runner = $this->fakeRunner(['tables' => FakeDatabaseRunner::ok("widgets\n"), 'grants' => FakeDatabaseRunner::ok($grants."\n")]);

            $this->artisan('master:backup-restore', ['file' => $file])
                ->assertExitCode(1)
                ->expectsOutputToContain('Missing privileges: TRIGGER (without it');

            $this->assertSame([], array_intersect(['drop-tables', 'import'], $runner->kinds()));
        }
    }

    public function test_refuses_a_dump_taken_without_seeing_a_trigger_that_already_existed(): void
    {
        $trigger = fn (string $created) => ['inventory' => FakeDatabaseRunner::inventory([['TRIGGER', '', 'audit', $created, '', 'root@localhost', true]])];
        $blind = $this->inventory([])->toDumpComment().FakeDatabaseRunner::DUMP;
        $legacy = FakeDatabaseRunner::DUMP;
        $lines = fn (string $name) => ['contents' => FakeDatabaseRunner::ok("/*!50003 CREATE*/ /*!50017 DEFINER=`root`@`localhost`*/ /*!50003 trigger\n  {$name}\n before insert on t */;;\n")];

        foreach ([
            'existed before the dump' => [$blind, $trigger(self::OLD), 1],
            'creation time unknown' => [$blind, $trigger(''), 1],
            'created after the dump' => [$blind, $trigger(self::NEW), 0],
            'older dump without any trigger' => [$legacy, $trigger(self::NEW), 1],
            'older dump with only another trigger' => [$legacy, $trigger(self::OLD) + $lines('`other`'), 1],
            'older dump with this trigger' => [$legacy, $trigger(self::OLD) + $lines('Audit'), 0],
        ] as $case => [$contents, $answers, $expected]) {
            $file = $this->dumpFile($contents);
            $runner = $this->fakeRunner($answers + ['tables' => FakeDatabaseRunner::ok("widgets\n")]);

            $this->artisan('master:backup-restore', ['file' => $file])->assertExitCode($expected);

            $this->assertSame($expected === 0, in_array('drop-tables', $runner->kinds(), true), $case);
        }
    }

    public function test_leaves_every_routine_alone_when_the_dump_carries_no_inventory(): void
    {
        $file = $this->dumpFile();
        $runner = $this->fakeRunner([
            'inventory' => FakeDatabaseRunner::inventory([['ROUTINE', 'PROCEDURE', 'some_proc', self::NEW, self::NEW, 'root@localhost', true]]),
        ]);

        $this->artisan('master:backup-restore', ['file' => $file])
            ->assertExitCode(0)
            ->expectsOutputToContain('some_proc');

        $this->assertNotContains('drop-programs', $runner->kinds());
    }

    /** Finding 2: the discrete fields lose to `url`, exactly as they do in Laravel. */
    public function test_restores_into_the_database_named_by_the_url(): void
    {
        config(['database.connections.tenant' => [
            'driver' => 'mysql', 'url' => 'mysql://url_user:url%2Fpass@10.0.0.9:3310/url_database',
            'host' => '127.0.0.1', 'port' => 3306, 'database' => 'bank_demo', 'username' => 'root', 'password' => 'secret',
        ]]);
        $file = $this->dumpFile();
        $runner = $this->fakeRunner(['tables' => FakeDatabaseRunner::ok("widgets\n")]);

        $this->artisan('master:backup-restore', ['file' => $file])->assertExitCode(0);

        foreach (['tables', 'inventory', 'grants', 'drop-tables', 'import'] as $kind) {
            $call = $runner->call($kind);
            $command = implode(' ', $call['command']);

            foreach (['10.0.0.9', '3310', 'url_user', 'url_database'] as $expected) {
                $this->assertStringContainsString($expected, $command, $kind);
            }

            $this->assertStringNotContainsString('bank_demo', $command, $kind);
            $this->assertSame('url/pass', $call['env']['MYSQL_PWD'], $kind);
        }
    }

    public function test_an_error_message_containing_console_tags_is_printed_literally(): void
    {
        $file = $this->dumpFile();
        $this->fakeRunner(['tables' => FakeDatabaseRunner::failure('bad </info><error>tag</error>')]);

        $this->artisan('master:backup-restore', ['file' => $file])
            ->assertExitCode(1)
            ->expectsOutputToContain('bad </info><error>tag</error>');
    }
}
