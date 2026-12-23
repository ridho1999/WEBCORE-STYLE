<?php

namespace CoreBank\Master\Tests\Support\Backup;

use CoreBank\Master\Support\Backup\DatabaseConnectionResolver;
use CoreBank\Master\Tests\TestCase;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class DatabaseConnectionResolverTest extends TestCase
{
    /** Compared against what Laravel itself would connect to, not against a hand-written expectation. */
    public function test_resolves_the_same_target_as_laravels_own_connection(): void
    {
        $base = ['driver' => 'mysql', 'host' => 'h', 'port' => 3306, 'database' => 'bank', 'username' => 'u', 'password' => 'p', 'prefix' => ''];

        $cases = [
            'plain' => $base,
            'url wins over discrete fields' => ['url' => 'mysql://a:b%2Fc@url-host:3310/other'] + $base,
            'partial url keeps the other fields' => ['url' => 'mysql://url-host'] + $base,
            'socket in the url query' => ['url' => 'mysql://url-host/other?unix_socket=/tmp/x.sock'] + $base,
            'read/write split' => ['read' => ['host' => ['replica']], 'write' => ['host' => ['primary']]] + $base,
            'write entry overrides the database' => ['read' => ['host' => 'replica'], 'write' => [['host' => 'primary', 'database' => 'w']]] + $base,
        ];

        foreach ($cases as $case => $config) {
            config(['database.connections.probe' => $config]);
            DB::purge('probe');
            $laravel = DB::connection('probe');
            $resolved = DatabaseConnectionResolver::resolve('probe');

            foreach (['host', 'port', 'database', 'username', 'password', 'unix_socket'] as $key) {
                $expected = $laravel->getConfig($key);
                $this->assertSame(is_array($expected) ? $expected[0] : $expected, $resolved[$key] ?? null, "{$case}: {$key}");
            }
        }

        DB::purge('probe');
    }

    public function test_refuses_a_connection_whose_write_host_laravel_would_pick_at_random(): void
    {
        config(['database.connections.probe' => ['driver' => 'mysql', 'host' => ['node-1', 'node-2'], 'database' => 'bank']]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('more than one write host');

        DatabaseConnectionResolver::resolve('probe');
    }

    public function test_an_unconfigured_connection_resolves_to_null(): void
    {
        $this->assertNull(DatabaseConnectionResolver::resolve('does-not-exist'));
        $this->assertNull(DatabaseConnectionResolver::identity(null));
    }
}
