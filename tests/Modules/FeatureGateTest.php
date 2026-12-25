<?php

namespace CoreBank\Master\Tests\Modules;

use CoreBank\Master\Modules\FeatureGate;
use CoreBank\Master\Tests\TestCase;
use Illuminate\Support\Facades\DB;

class FeatureGateTest extends TestCase
{
    public function test_inactive_when_no_row_exists(): void
    {
        $gate = new FeatureGate();

        $this->assertFalse($gate->isActive('merchant'));
    }

    public function test_inactive_when_row_active_false(): void
    {
        DB::table('tenant_feature_flags')->insert([
            'module_key' => 'merchant',
            'active' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $gate = new FeatureGate();

        $this->assertFalse($gate->isActive('merchant'));
    }

    public function test_active_when_row_active_true(): void
    {
        DB::table('tenant_feature_flags')->insert([
            'module_key' => 'merchant',
            'active' => true,
            'activated_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $gate = new FeatureGate();

        $this->assertTrue($gate->isActive('merchant'));
    }

    public function test_active_keys_returns_only_the_active_subset_in_one_query(): void
    {
        DB::table('tenant_feature_flags')->insert([
            ['module_key' => 'merchant', 'active' => true, 'activated_at' => now(), 'created_at' => now(), 'updated_at' => now()],
            ['module_key' => 'device', 'active' => false, 'activated_at' => null, 'created_at' => now(), 'updated_at' => now()],
        ]);

        $gate = new FeatureGate();

        $queryCount = 0;
        DB::listen(function () use (&$queryCount): void {
            $queryCount++;
        });

        $result = $gate->activeKeys(['merchant', 'device', 'brand']);

        $this->assertSame(['merchant'], $result);
        $this->assertSame(1, $queryCount);
    }

    public function test_active_keys_returns_empty_array_for_empty_input_without_querying(): void
    {
        $gate = new FeatureGate();

        $queryCount = 0;
        DB::listen(function () use (&$queryCount): void {
            $queryCount++;
        });

        $this->assertSame([], $gate->activeKeys([]));
        $this->assertSame(0, $queryCount);
    }
}
