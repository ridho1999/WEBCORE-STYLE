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
}
