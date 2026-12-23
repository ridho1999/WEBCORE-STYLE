<?php

namespace CoreBank\Master\Tests\Support\Backup;

use CoreBank\Master\Support\Backup\DatabaseGrants;
use PHPUnit\Framework\TestCase;

class DatabaseGrantsTest extends TestCase
{
    public function test_reads_global_and_database_level_privileges(): void
    {
        $grants = new DatabaseGrants([
            "GRANT USAGE ON *.* TO `u`@`%` IDENTIFIED BY PASSWORD '*ABC'",
            'GRANT SELECT, ALTER ROUTINE, LOCK TABLES ON `bank`.* TO `u`@`%`',
            'GRANT EXECUTE ON PROCEDURE `bank`.`p` TO `u`@`%`',
            'GRANT EVENT ON `unrelated`.* TO `u`@`%`',
        ], 'bank');

        $this->assertTrue($grants->allows('ALTER ROUTINE'));
        $this->assertTrue($grants->allows('LOCK TABLES'));
        $this->assertFalse($grants->allows('EXECUTE'));
        $this->assertFalse($grants->allows('EVENT'));
        $this->assertFalse($grants->allowsForeignDefiner(false));
    }

    public function test_all_privileges_on_a_database_does_not_include_global_ones(): void
    {
        $grants = new DatabaseGrants(['GRANT ALL PRIVILEGES ON `bank`.* TO `u`@`%`'], 'bank');

        $this->assertTrue($grants->allows('TRIGGER'));
        $this->assertFalse($grants->allowsForeignDefiner(false));
    }

    public function test_database_names_are_matched_as_patterns(): void
    {
        $allows = fn (string $pattern, string $database) => (new DatabaseGrants(["GRANT DROP ON `{$pattern}`.* TO `u`@`%`"], $database))->allows('DROP');

        $this->assertTrue($allows('bank\_%', 'bank_demo'));
        $this->assertFalse($allows('bank\_%', 'bankXdemo'));
        $this->assertTrue($allows('bank_demo', 'bankXdemo'));
        $this->assertFalse($allows('bank', 'bank_demo'));
    }

    public function test_what_cannot_be_confirmed_counts_as_not_granted(): void
    {
        foreach (['GRANT `app_role`@`%` TO `u`@`%`', 'GRANT DROP ON `bank`.`one_table` TO `u`@`%`', 'REVOKE DROP ON `bank`.* FROM `u`@`%`'] as $line) {
            $this->assertFalse((new DatabaseGrants([$line], 'bank'))->allows('DROP'), $line);
        }
    }

    /** The server applies only the most specific pattern, so a broad one proves nothing. */
    public function test_a_privilege_must_be_in_every_matching_grant_of_one_grantee(): void
    {
        $broad = 'GRANT ALL PRIVILEGES ON `ban%`.* TO `u`@`%`';
        $narrow = 'GRANT DROP, SELECT ON `bank`.* TO `u`@`%`';

        foreach ([[$broad, $narrow], [$narrow, $broad]] as $lines) {
            $grants = new DatabaseGrants($lines, 'bank');
            $this->assertTrue($grants->allows('DROP'));
            $this->assertFalse($grants->allows('TRIGGER'));
        }

        // A role MariaDB lists separately adds to the account's own rights.
        $grants = new DatabaseGrants([$narrow, 'GRANT TRIGGER ON `bank`.* TO `r`'], 'bank');
        $this->assertTrue($grants->allows('DROP'));
        $this->assertTrue($grants->allows('TRIGGER'));
    }

    public function test_a_partial_revoke_is_never_read_as_granted(): void
    {
        $grants = new DatabaseGrants(['GRANT SELECT, DROP ON *.* TO `u`@`%`', 'REVOKE DROP ON `bank`.* FROM `u`@`%`'], 'bank');

        $this->assertFalse($grants->allows('DROP'));
        $this->assertTrue($grants->allows('SELECT'));

        $elsewhere = new DatabaseGrants(['GRANT DROP ON *.* TO `u`@`%`', 'REVOKE DROP ON `unrelated`.* FROM `u`@`%`'], 'bank');
        $this->assertTrue($elsewhere->allows('DROP'));
    }

    public function test_mysql_8_also_needs_system_user_to_recreate_another_definer(): void
    {
        $grants = new DatabaseGrants(['GRANT SUPER ON *.* TO `u`@`%`'], 'bank');

        $this->assertTrue($grants->allowsForeignDefiner(false));
        $this->assertFalse($grants->allowsForeignDefiner(true));
    }
}
