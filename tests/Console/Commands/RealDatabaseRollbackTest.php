<?php

namespace CoreBank\Master\Tests\Console\Commands;

use CoreBank\Master\Tests\TestCase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use PDO;
use Symfony\Component\Console\Output\BufferedOutput;
use ZipArchive;

/**
 * End-to-end backup / patch-apply / rollback against a REAL MariaDB or MySQL
 * server: no fake process runner anywhere. What a dump contains, what a
 * limited account is allowed to see, and what a server refuses on import
 * cannot be proven with canned process results.
 *
 * Skipped unless an administrative account on a THROWAWAY server is given:
 *
 *   MASTER_TEST_DB_HOST=127.0.0.1 MASTER_TEST_DB_PORT=3306 \
 *   MASTER_TEST_DB_ADMIN=admin MASTER_TEST_DB_ADMIN_PASSWORD=... \
 *   vendor/bin/phpunit tests/Console/Commands/RealDatabaseRollbackTest.php
 *
 * MASTER_TEST_DB_MYSQL / MASTER_TEST_DB_MYSQLDUMP optionally override the
 * client binaries.
 */
class RealDatabaseRollbackTest extends TestCase
{
    private const PASSWORD = 'tenant-pw';

    /** Least-privilege account: may run patches, but has no routine or event rights. */
    private const LIMITED = 'SELECT, INSERT, UPDATE, DELETE, CREATE, DROP, ALTER, INDEX, LOCK TABLES, CREATE VIEW, SHOW VIEW, TRIGGER, EXECUTE';

    private PDO $admin;

    /** An ordinary DBA: SUPER, but not MySQL's SYSTEM_USER. Defines the fixtures. */
    private PDO $dba;

    private string $bank;

    private string $other;

    private string $user;

    private string $installRoot;

    protected function setUp(): void
    {
        if (! getenv('MASTER_TEST_DB_HOST')) {
            $this->markTestSkipped('MASTER_TEST_DB_HOST is not set; no real database server to test against.');
        }

        parent::setUp();

        $id = bin2hex(random_bytes(4));
        $this->bank = "master_test_{$id}_bank";
        $this->other = "master_test_{$id}_other";
        $this->user = "mt_{$id}";

        $this->admin = new PDO(
            sprintf('mysql:host=%s;port=%d', getenv('MASTER_TEST_DB_HOST'), $this->port()),
            getenv('MASTER_TEST_DB_ADMIN') ?: 'root',
            getenv('MASTER_TEST_DB_ADMIN_PASSWORD') ?: '',
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
        );

        foreach ([$this->bank, $this->other] as $database) {
            $this->admin->exec("CREATE DATABASE `{$database}`");
            $this->admin->exec("CREATE TABLE `{$database}`.customers (id INT PRIMARY KEY, name VARCHAR(50))");
            $this->admin->exec("INSERT INTO `{$database}`.customers VALUES (1, 'original')");
        }

        foreach ([$this->user, "{$this->user}_dba"] as $user) {
            $this->admin->exec("CREATE USER '{$user}'@'%' IDENTIFIED BY '".self::PASSWORD."'");
        }

        $this->admin->exec("GRANT SUPER ON *.* TO '{$this->user}_dba'@'%'");
        $this->admin->exec("GRANT ALL PRIVILEGES ON `{$this->bank}`.* TO '{$this->user}_dba'@'%'");
        $this->dba = new PDO(
            sprintf('mysql:host=%s;port=%d;dbname=%s', getenv('MASTER_TEST_DB_HOST'), $this->port(), $this->bank),
            "{$this->user}_dba",
            self::PASSWORD,
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
        );

        $this->installRoot = sys_get_temp_dir().'/patch-real-install-'.$id;
        mkdir($this->installRoot, 0755, true);

        config([
            'master.backup.path' => sys_get_temp_dir().'/patch-real-backup-'.$id,
            'master.backup.mysql_path' => getenv('MASTER_TEST_DB_MYSQL') ?: 'mysql',
            'master.backup.mysqldump_path' => getenv('MASTER_TEST_DB_MYSQLDUMP') ?: 'mysqldump',
            'master.patch.install_path' => $this->installRoot,
            'master.patch.version_file' => sys_get_temp_dir().'/patch-real-version-'.$id,
            'database.connections.tenant' => $this->connection($this->bank),
        ]);
    }

    protected function tearDown(): void
    {
        if (isset($this->admin)) {
            foreach (array_keys(DB::getConnections()) as $name) {
                if ($name !== 'testbench') {
                    DB::purge($name);
                }
            }

            $this->admin->exec("DROP DATABASE IF EXISTS `{$this->bank}`");
            $this->admin->exec("DROP DATABASE IF EXISTS `{$this->other}`");
            $this->admin->exec("DROP USER IF EXISTS '{$this->user}'@'%', '{$this->user}_dba'@'%'");
        }

        parent::tearDown();
    }

    private function port(): int
    {
        return (int) (getenv('MASTER_TEST_DB_PORT') ?: 3306);
    }

    private function connection(string $database, array $overrides = []): array
    {
        return [
            'driver' => 'mysql',
            'host' => getenv('MASTER_TEST_DB_HOST'),
            'port' => $this->port(),
            'database' => $database,
            'username' => $this->user,
            'password' => self::PASSWORD,
            'prefix' => '',
            ...$overrides,
        ];
    }

    private function grant(string $privileges, ?string $database = null): void
    {
        $this->admin->exec("GRANT {$privileges} ON `".($database ?? $this->bank)."`.* TO '{$this->user}'@'%'");
    }

    private function grantGlobal(string $privileges): void
    {
        $this->admin->exec("GRANT {$privileges} ON *.* TO '{$this->user}'@'%'");
    }

    private function isMySql8(): bool
    {
        $version = (string) $this->admin->getAttribute(PDO::ATTR_SERVER_VERSION);

        return ! str_contains($version, 'MariaDB') && version_compare($version, '8.0.16', '>=');
    }

    /** Everything needed to dump and recreate objects another account defined. */
    private function grantFullAccess(): void
    {
        $this->grant('ALL PRIVILEGES');
        $this->grantGlobal('SUPER');
        $this->grantGlobal('SELECT');

        if ($this->isMySql8()) {
            $this->grantGlobal('SYSTEM_USER');
        }
    }

    private function inBank(string ...$statements): void
    {
        foreach ($statements as $statement) {
            $this->dba->exec($statement);
        }
    }

    private function column(string $sql): array
    {
        return $this->admin->query($sql)->fetchAll(PDO::FETCH_COLUMN);
    }

    private function tables(?string $database = null): array
    {
        return $this->column("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = '".($database ?? $this->bank)."' ORDER BY 1");
    }

    private function routines(): array
    {
        return $this->column("SELECT ROUTINE_NAME FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA = '{$this->bank}' ORDER BY 1");
    }

    private function events(): array
    {
        return $this->column("SELECT EVENT_NAME FROM information_schema.EVENTS WHERE EVENT_SCHEMA = '{$this->bank}' ORDER BY 1");
    }

    private function triggers(): array
    {
        return $this->column("SELECT TRIGGER_NAME FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = '{$this->bank}' ORDER BY 1");
    }

    private function customers(?string $database = null): array
    {
        return $this->column('SELECT name FROM `'.($database ?? $this->bank).'`.customers ORDER BY id');
    }

    private function callProcedure(string $name): string
    {
        $statement = $this->admin->query("CALL `{$this->bank}`.`{$name}`()");
        $value = (string) $statement->fetchColumn();
        $statement->closeCursor();

        return $value;
    }

    /**
     * Runs a patch with one migration whose up() is $body.
     *
     * @return array{0: int, 1: string} [exit code, console output]
     */
    private function applyPatch(string $body): array
    {
        static $sequence = 0;

        $filename = sprintf('9999_02_01_%06d_real_database_migration.php', ++$sequence);
        $installed = ltrim(\Composer\InstalledVersions::getPrettyVersion('core-bank/master') ?? '', 'vV');
        $path = sys_get_temp_dir().'/patch-real-zip-'.uniqid().'.zip';

        $zip = new ZipArchive();
        $zip->open($path, ZipArchive::CREATE);
        $zip->addFromString('manifest.json', json_encode([
            'patch_type' => 'incremental',
            'from_version' => $installed,
            'to_version' => '99.0.0',
            'changelog' => 'Real database test.',
            'created_at' => '2026-12-23T00:00:00+00:00',
            'changed_files' => [],
            'added_files' => [],
            'removed_files' => [],
            'new_migrations' => [$filename],
        ]));
        $zip->addFromString('migrations/'.$filename, <<<PHP
            <?php

            use Illuminate\\Database\\Migrations\\Migration;
            use Illuminate\\Support\\Facades\\DB;

            return new class extends Migration
            {
                public \$withinTransaction = false;

                public function up(): void
                {
                    {$body}
                }
            };
            PHP);
        $zip->close();

        return $this->runArtisan('master:patch-apply', ['path' => $path]);
    }

    /** @return array{0: int, 1: string} */
    private function runArtisan(string $command, array $arguments = []): array
    {
        $this->withoutMockingConsoleOutput();

        // An explicit buffer: Artisan::output() would only return what the
        // NESTED `migrate` call printed, not the command's own messages.
        $output = new BufferedOutput();
        $exit = Artisan::call($command, $arguments, $output);

        return [$exit, $output->fetch()];
    }

    private function newestBackup(): string
    {
        $files = glob(config('master.backup.path').'/*.sql.gz') ?: [];
        $this->assertNotEmpty($files, 'no backup file was written');
        sort($files);

        return basename(end($files));
    }

    public function test_rollback_keeps_programs_that_predate_the_patch_and_removes_the_ones_it_created(): void
    {
        $this->grantFullAccess();
        $this->inBank(
            "CREATE PROCEDURE old_proc() SELECT 'v1'",
            'CREATE FUNCTION old_func() RETURNS INT DETERMINISTIC NO SQL RETURN 7',
            'CREATE EVENT old_event ON SCHEDULE EVERY 1 DAY DO SELECT 1',
            'CREATE VIEW old_view AS SELECT id FROM customers',
            'CREATE TRIGGER old_trigger BEFORE INSERT ON customers FOR EACH ROW SET NEW.id = NEW.id',
        );

        [$exit, $output] = $this->applyPatch(<<<'PHP'
            DB::statement('CREATE TABLE new_table (id INT)');
            DB::statement('CREATE VIEW new_view AS SELECT 1 AS one');
            DB::unprepared('CREATE PROCEDURE new_proc() SELECT 1');
            DB::unprepared('CREATE FUNCTION new_func() RETURNS INT DETERMINISTIC NO SQL RETURN 1');
            DB::unprepared('CREATE EVENT new_event ON SCHEDULE EVERY 1 DAY DO SELECT 1');
            DB::unprepared('DROP PROCEDURE old_proc');
            DB::unprepared("CREATE PROCEDURE old_proc() SELECT 'v2'");
            DB::unprepared('DROP EVENT old_event');
            DB::statement("UPDATE customers SET name = 'corrupted'");
            throw new RuntimeException('forced failure');
            PHP);

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('Rollback succeeded', $output);
        $this->assertSame(['original'], $this->customers());
        $this->assertNotContains('new_table', $this->tables());
        $this->assertNotContains('new_view', $this->tables());
        $this->assertContains('old_view', $this->tables());
        $this->assertSame(['old_func', 'old_proc'], $this->routines());
        $this->assertSame(['old_event'], $this->events());
        $this->assertSame(['old_trigger'], $this->triggers());
        $this->assertSame('v1', $this->callProcedure('old_proc'));
    }

    public function test_plain_backup_and_restore_keeps_existing_programs(): void
    {
        $this->grantFullAccess();
        $this->inBank("CREATE PROCEDURE old_proc() SELECT 'v1'", 'CREATE EVENT old_event ON SCHEDULE EVERY 1 DAY DO SELECT 1');

        $this->assertSame(0, $this->runArtisan('master:backup-database')[0]);
        $this->inBank("UPDATE customers SET name = 'later'");
        [$exit, $output] = $this->runArtisan('master:backup-restore', ['file' => $this->newestBackup()]);

        $this->assertSame(0, $exit, $output);
        $this->assertSame(['original'], $this->customers());
        $this->assertSame(['old_proc'], $this->routines());
        $this->assertSame(['old_event'], $this->events());
    }

    /**
     * EXECUTE without ALTER ROUTINE: tables used to be dropped first, then
     * DROP PROCEDURE failed with error 1370, leaving zero tables. Such an
     * account also cannot dump the routine (mysqldump exits 2) or events
     * (error 1044), so requesting them unconditionally would break every backup.
     */
    public function test_an_account_without_routine_or_event_privileges_can_still_back_up_and_roll_back(): void
    {
        $this->grant(self::LIMITED);
        $this->inBank("CREATE PROCEDURE dba_proc() SELECT 'v1'", 'CREATE EVENT dba_event ON SCHEDULE EVERY 1 DAY DO SELECT 1');

        [$exit, $output] = $this->applyPatch(<<<'PHP'
            DB::statement("UPDATE customers SET name = 'corrupted'");
            throw new RuntimeException('forced failure');
            PHP);

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('dba_proc', $output);
        $this->assertStringContainsString('Rollback succeeded', $output);
        $this->assertSame(['original'], $this->customers());
        $this->assertSame('v1', $this->callProcedure('dba_proc'));
        $this->assertSame(['dba_event'], $this->events());
    }

    /** Error 1370 for real: it must strike while every table still exists. */
    public function test_a_routine_that_may_not_be_dropped_stops_the_restore_with_every_table_intact(): void
    {
        $this->grant(self::LIMITED);
        $this->assertSame(0, $this->runArtisan('master:backup-database')[0]);
        $this->inBank("CREATE PROCEDURE added_later() SELECT 'v1'", "UPDATE customers SET name = 'later'");

        [$exit, $output] = $this->runArtisan('master:backup-restore', ['file' => $this->newestBackup()]);

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('1370', $output);
        $this->assertStringContainsString('no table or view was dropped', $output);
        $this->assertSame(['later'], $this->customers());
        $this->assertSame(['added_later'], $this->routines());
    }

    /** The creator of a routine may drop it without holding ALTER ROUTINE on the database. */
    public function test_a_limited_account_can_roll_back_a_routine_and_oddly_named_tables_its_patch_created(): void
    {
        $this->grant(self::LIMITED.', CREATE ROUTINE');

        [$exit, $output] = $this->applyPatch(<<<'PHP'
            DB::unprepared('CREATE PROCEDURE `new``procé`() SELECT 1');
            DB::unprepared('CREATE TABLE `odd``tablé\\name` (id INT)');
            throw new RuntimeException('forced failure');
            PHP);

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('Rollback succeeded', $output);
        $this->assertSame([], $this->routines());
        $this->assertSame([], preg_grep('/^odd/', $this->tables()));
    }

    /** MariaDB only: packages can be dropped in Oracle mode only. */
    public function test_rollback_removes_a_package_the_patch_created_and_keeps_an_existing_one(): void
    {
        if ($this->isMySql8()) {
            $this->markTestSkipped('Packages only exist on MariaDB.');
        }

        $this->grantFullAccess();
        $this->inBank('SET sql_mode = ORACLE', 'CREATE PACKAGE old_pkg AS PROCEDURE a; END', 'CREATE PACKAGE BODY old_pkg AS PROCEDURE a AS BEGIN SELECT 1; END; END');

        [$exit, $output] = $this->applyPatch(<<<'PHP'
            DB::unprepared('SET sql_mode = ORACLE');
            DB::unprepared('CREATE PACKAGE new_pkg AS PROCEDURE a; END');
            DB::unprepared('CREATE PACKAGE BODY new_pkg AS PROCEDURE a AS BEGIN SELECT 1; END; END');
            throw new RuntimeException('forced failure');
            PHP);

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('Rollback succeeded', $output);
        $this->assertSame(['old_pkg', 'old_pkg'], $this->routines());
    }

    /** The routine's own definer can dump it, but could not re-import it. */
    public function test_a_routine_the_account_can_read_but_not_recreate_is_left_alone(): void
    {
        $this->grant(self::LIMITED);
        $this->inBank("CREATE DEFINER='{$this->user}'@'%' PROCEDURE own_proc() SELECT 'v1'", 'CREATE VIEW plain_view AS SELECT 1 AS one');
        $this->inBank("ALTER DEFINER='{$this->user}'@'%' VIEW plain_view AS SELECT 1 AS one");

        [$exit, $output] = $this->applyPatch("throw new RuntimeException('forced failure');");

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('Rollback succeeded', $output);
        $this->assertSame(['original'], $this->customers());
        $this->assertContains('plain_view', $this->tables());
        $this->assertSame('v1', $this->callProcedure('own_proc'));
    }

    /** ALL PRIVILEGES on one database: may drop a DBA's routine, may not read its body. */
    public function test_rollback_is_reported_incomplete_when_the_patch_replaced_a_routine_the_dump_could_not_capture(): void
    {
        $this->grant('ALL PRIVILEGES');
        $this->inBank("CREATE PROCEDURE dba_proc() SELECT 'v1'", "CREATE PROCEDURE untouched_proc() SELECT 'v1'");
        sleep(1); // LAST_ALTERED has one-second resolution

        [$exit, $output] = $this->applyPatch(<<<'PHP'
            DB::unprepared('CREATE PROCEDURE new_proc() SELECT 1');
            DB::unprepared('DROP PROCEDURE dba_proc');
            DB::unprepared("CREATE PROCEDURE dba_proc() SELECT 'v2'");
            throw new RuntimeException('forced failure');
            PHP);

        $this->assertSame(1, $exit);
        $this->assertStringNotContainsString('Rollback succeeded', $output);
        $this->assertStringContainsString('ROLLBACK INCOMPLETE', $output);
        $this->assertStringContainsString('dba_proc', $output);
        $this->assertSame(['original'], $this->customers());
        $this->assertSame(['dba_proc', 'untouched_proc'], $this->routines());
    }

    /** A dump written before inventories existed says nothing about routines. */
    public function test_restoring_an_older_dump_never_drops_routines_or_events_it_does_not_describe(): void
    {
        $this->grantFullAccess();
        $this->inBank("CREATE PROCEDURE old_proc() SELECT 'v1'", 'CREATE EVENT old_event ON SCHEDULE EVERY 1 DAY DO SELECT 1');
        mkdir(config('master.backup.path'), 0700, true);

        $dump = shell_exec(sprintf(
            'MYSQL_PWD=%s %s --host %s --port %d --user %s --single-transaction %s 2>/dev/null',
            escapeshellarg(self::PASSWORD),
            escapeshellarg(config('master.backup.mysqldump_path')),
            escapeshellarg(getenv('MASTER_TEST_DB_HOST')),
            $this->port(),
            escapeshellarg($this->user),
            escapeshellarg($this->bank),
        ));
        file_put_contents(config('master.backup.path').'/legacy.sql.gz', gzencode($dump));
        $this->inBank("UPDATE customers SET name = 'later'");

        [$exit, $output] = $this->runArtisan('master:backup-restore', ['file' => 'legacy.sql.gz']);

        $this->assertSame(0, $exit, $output);
        $this->assertStringContainsString('old_proc', $output);
        $this->assertSame(['original'], $this->customers());
        $this->assertSame(['old_proc'], $this->routines());
        $this->assertSame(['old_event'], $this->events());
    }

    /**
     * Recovery path after an incomplete rollback: the operator grants more
     * privileges and re-runs the restore. Routines that were invisible when
     * the dump was taken are now visible, but were not created by the patch.
     */
    public function test_a_routine_that_was_invisible_at_dump_time_survives_a_restore_with_more_privileges(): void
    {
        $this->grant(str_replace(', EXECUTE', '', self::LIMITED));
        $this->inBank("CREATE PROCEDURE hidden_proc() SELECT 'v1'", 'CREATE EVENT hidden_event ON SCHEDULE EVERY 1 DAY DO SELECT 1');
        sleep(1);

        $this->assertSame(0, $this->runArtisan('master:backup-database')[0]);
        $this->grant('ALL PRIVILEGES');
        $this->inBank('CREATE PROCEDURE created_after_the_dump() SELECT 1');
        [$exit, $output] = $this->runArtisan('master:backup-restore', ['file' => $this->newestBackup()]);

        $this->assertSame(0, $exit, $output);
        $this->assertSame(['hidden_proc'], $this->routines());
        $this->assertSame(['hidden_event'], $this->events());
    }

    /** MySQL 8: SUPER alone cannot recreate an object whose DEFINER holds SYSTEM_USER, as root does. */
    public function test_restore_is_refused_before_dropping_anything_when_a_definer_is_a_mysql_system_user(): void
    {
        if (! $this->isMySql8()) {
            $this->markTestSkipped('SYSTEM_USER only exists on MySQL 8.0.16+.');
        }

        $this->grant('ALL PRIVILEGES');
        $this->grantGlobal('SUPER');
        $this->admin->exec("CREATE VIEW `{$this->bank}`.root_view AS SELECT 1 AS one");

        $this->assertSame(0, $this->runArtisan('master:backup-database')[0]);
        [$exit, $output] = $this->runArtisan('master:backup-restore', ['file' => $this->newestBackup()]);

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('SYSTEM_USER', $output);
        $this->assertStringContainsString('nothing was dropped', $output);
        $this->assertSame(['customers', 'root_view'], $this->tables());
    }

    /** Tables must never be dropped when the import is already known to fail. */
    public function test_patch_is_refused_up_front_when_the_account_could_not_restore_the_dump(): void
    {
        $this->grant(str_replace(', LOCK TABLES', '', self::LIMITED));

        [$exit, $output] = $this->applyPatch("DB::statement(\"UPDATE customers SET name = 'corrupted'\"); throw new RuntimeException('forced failure');");

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('LOCK TABLES', $output);
        $this->assertStringContainsString('no files were touched', $output);
        $this->assertSame(['original'], $this->customers());
    }

    public function test_restore_is_refused_before_dropping_anything_when_a_definer_could_not_be_recreated(): void
    {
        $this->grant('ALL PRIVILEGES');
        $this->inBank('CREATE VIEW dba_view AS SELECT id FROM customers');

        $this->assertSame(0, $this->runArtisan('master:backup-database')[0]);
        [$exit, $output] = $this->runArtisan('master:backup-restore', ['file' => $this->newestBackup()]);

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('DEFINER', $output);
        $this->assertSame(['customers', 'dba_view'], $this->tables());
        $this->assertSame(['original'], $this->customers());
    }

    /**
     * Without TRIGGER the account cannot see triggers: mysqldump leaves them
     * out without an error, and dropping the tables destroys them.
     */
    public function test_patch_is_refused_when_the_account_cannot_see_triggers(): void
    {
        $this->grant(str_replace(', TRIGGER', '', self::LIMITED));
        $this->inBank('CREATE TRIGGER audit_trigger BEFORE INSERT ON customers FOR EACH ROW SET NEW.id = NEW.id');

        [$exit, $output] = $this->applyPatch("DB::statement(\"UPDATE customers SET name = 'corrupted'\"); throw new RuntimeException('forced failure');");

        $this->assertSame(['audit_trigger'], $this->triggers(), $output);
        $this->assertSame(1, $exit);
        $this->assertStringContainsString('no files were touched', $output);
        $this->assertStringContainsString('Missing privileges: TRIGGER', $output);
        $this->assertStringNotContainsString('Rollback succeeded', $output);
        $this->assertSame(['original'], $this->customers());
    }

    public function test_restore_is_refused_when_the_account_cannot_see_triggers(): void
    {
        $this->grant(str_replace(', TRIGGER', '', self::LIMITED));
        $this->inBank('CREATE TRIGGER audit_trigger BEFORE INSERT ON customers FOR EACH ROW SET NEW.id = NEW.id');
        $this->assertSame(0, $this->runArtisan('master:backup-database')[0]);

        [$exit, $output] = $this->runArtisan('master:backup-restore', ['file' => $this->newestBackup()]);

        $this->assertSame(['audit_trigger'], $this->triggers(), $output);
        $this->assertSame(1, $exit);
        $this->assertStringContainsString('Missing privileges: TRIGGER', $output);
    }

    /** Granting TRIGGER afterwards does not put the triggers into a dump taken before. */
    public function test_a_dump_taken_without_trigger_visibility_is_refused_after_the_grant_too(): void
    {
        $this->grant(str_replace(', TRIGGER', '', self::LIMITED));
        $this->inBank('CREATE TRIGGER audit_trigger BEFORE INSERT ON customers FOR EACH ROW SET NEW.id = NEW.id');
        sleep(1);
        $this->assertSame(0, $this->runArtisan('master:backup-database')[0]);
        $this->grant('TRIGGER');

        [$exit, $output] = $this->runArtisan('master:backup-restore', ['file' => $this->newestBackup()]);

        $this->assertSame(['audit_trigger'], $this->triggers(), $output);
        $this->assertSame(1, $exit);
        $this->assertStringContainsString('audit_trigger', $output);

        // Nothing at risk any more: created after the dump, so removing it is correct.
        $this->inBank('DROP TRIGGER audit_trigger', 'CREATE TRIGGER newer_trigger BEFORE INSERT ON customers FOR EACH ROW SET NEW.id = NEW.id');
        [$exit, $output] = $this->runArtisan('master:backup-restore', ['file' => $this->newestBackup()]);
        $this->assertSame(0, $exit, $output);
        $this->assertSame([], $this->triggers());
    }

    /** A dump from before inventories existed is judged by whether it contains any trigger. */
    public function test_an_older_dump_is_refused_only_when_it_contains_none_of_the_existing_triggers(): void
    {
        $this->grantFullAccess();
        $this->inBank('CREATE TRIGGER audit_trigger BEFORE INSERT ON customers FOR EACH ROW SET NEW.id = NEW.id');
        mkdir(config('master.backup.path'), 0700, true);

        foreach (['--skip-triggers' => 1, '--triggers' => 0] as $option => $expected) {
            $dump = shell_exec(sprintf(
                'MYSQL_PWD=%s %s --host %s --port %d --user %s --comments --single-transaction %s %s 2>/dev/null',
                escapeshellarg(self::PASSWORD),
                escapeshellarg(config('master.backup.mysqldump_path')),
                escapeshellarg(getenv('MASTER_TEST_DB_HOST')),
                $this->port(),
                escapeshellarg($this->user),
                $option,
                escapeshellarg($this->bank),
            ));
            file_put_contents(config('master.backup.path').'/legacy.sql.gz', gzencode($dump));

            [$exit, $output] = $this->runArtisan('master:backup-restore', ['file' => 'legacy.sql.gz']);

            $this->assertSame($expected, $exit, $output);
            $this->assertSame(['audit_trigger'], $this->triggers(), $output);
        }
    }

    /**
     * Finding 2: both connections share a `url` naming one database while the
     * tenant's discrete `database` field names another.
     */
    public function test_backup_and_rollback_act_on_the_database_named_by_the_url(): void
    {
        $this->grant('ALL PRIVILEGES');
        $this->grant('ALL PRIVILEGES', $this->other);
        $url = sprintf('mysql://%s:%s@%s:%d/%s', $this->user, self::PASSWORD, getenv('MASTER_TEST_DB_HOST'), $this->port(), $this->other);
        config(['database.connections.tenant' => $this->connection($this->bank, ['url' => $url])]);

        [$exit, $output] = $this->applyPatch(<<<'PHP'
            DB::statement("UPDATE customers SET name = 'corrupted'");
            DB::statement('CREATE TABLE leftover (id INT)');
            throw new RuntimeException('forced failure');
            PHP);

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('Rollback succeeded', $output);
        $this->assertSame(['original'], $this->customers($this->other));
        $this->assertNotContains('leftover', $this->tables($this->other));
        $this->assertSame(['original'], $this->customers($this->bank));
        $this->assertSame(['customers'], $this->tables($this->bank));
    }

    public function test_a_truncated_dump_is_refused_with_every_table_intact(): void
    {
        $this->grant('ALL PRIVILEGES');
        mkdir(config('master.backup.path'), 0700, true);
        file_put_contents(config('master.backup.path').'/truncated.sql.gz', gzencode("-- MySQL dump 10.19\n"));

        [$exit, $output] = $this->runArtisan('master:backup-restore', ['file' => 'truncated.sql.gz']);

        $this->assertSame(1, $exit, $output);
        $this->assertSame(['customers'], $this->tables());
        $this->assertSame(['original'], $this->customers());
    }

    /** The lock is held by a connection that is neither the default nor the migrate target. */
    public function test_rollback_releases_a_transaction_left_open_on_another_connection(): void
    {
        $this->grant('ALL PRIVILEGES');
        config(['database.connections.reporting' => $this->connection($this->bank)]);

        [$exit, $output] = $this->applyPatch(<<<'PHP'
            DB::connection('reporting')->beginTransaction();
            DB::connection('reporting')->statement("UPDATE customers SET name = 'uncommitted'");
            throw new RuntimeException('forced failure');
            PHP);

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('Rollback succeeded', $output);
        $this->assertSame(['original'], $this->customers());
    }

    /** MariaDB's client echoes the failing statement: a whole INSERT of customer rows. */
    public function test_a_failed_import_never_prints_or_logs_customer_rows(): void
    {
        $this->grant('ALL PRIVILEGES');
        mkdir(config('master.backup.path'), 0700, true);
        file_put_contents(config('master.backup.path').'/broken.sql.gz', gzencode(
            "-- MySQL dump 10.19\nCREATE TABLE pii (id VARCHAR(40) PRIMARY KEY, n TEXT);\n"
            ."INSERT INTO pii VALUES ('CUSTOMER-KEY','CUSTOMER-ROW'),('CUSTOMER-KEY','CUSTOMER-ROW');\n-- Dump completed on 2026-12-23\n"
        ));
        Log::spy();

        [$exit, $output] = $this->runArtisan('master:backup-restore', ['file' => 'broken.sql.gz']);

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('1062', $output);
        $this->assertStringNotContainsString('CUSTOMER', $output);
        Log::shouldHaveReceived('error')->withArgs(
            fn ($message, $context = []) => str_contains($message, '1062') && ! str_contains($message.json_encode($context), 'CUSTOMER')
        );
    }
}
