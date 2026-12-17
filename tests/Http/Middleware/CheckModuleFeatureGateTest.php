<?php

namespace CoreBank\Master\Tests\Http\Middleware;

use CoreBank\Master\Tests\TestCase;
use Illuminate\Support\Facades\DB;

class CheckModuleFeatureGateTest extends TestCase
{
    public function test_blocks_direct_url_when_feature_inactive(): void
    {
        $response = $this->get('/modules/merchant');

        $response->assertForbidden();
    }

    public function test_allows_when_feature_active(): void
    {
        DB::table('tenant_feature_flags')->insert([
            'module_key' => 'merchant',
            'active' => true,
            'activated_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->get('/modules/merchant');

        $response->assertOk();
    }
}
