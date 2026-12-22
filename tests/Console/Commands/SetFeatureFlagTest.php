<?php

namespace CoreBank\Master\Tests\Console\Commands;

use CoreBank\Master\Tests\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

class SetFeatureFlagTest extends TestCase
{
    public function test_rejects_unknown_module_key(): void
    {
        $this->artisan('master:set-feature', ['module' => 'does_not_exist'])->assertExitCode(1);

        $this->assertDatabaseMissing('tenant_feature_flags', ['module_key' => 'does_not_exist']);
    }

    public function test_activates_a_module_and_sets_activated_at(): void
    {
        Http::fake();

        $this->artisan('master:set-feature', ['module' => 'merchant', '--active' => '1'])->assertExitCode(0);

        $row = DB::table('tenant_feature_flags')->where('module_key', 'merchant')->first();
        $this->assertTrue((bool) $row->active);
        $this->assertNotNull($row->activated_at);
    }

    public function test_deactivates_a_module_and_preserves_prior_activated_at(): void
    {
        Http::fake();
        $originalActivatedAt = now()->subDays(3);
        DB::table('tenant_feature_flags')->insert([
            'module_key' => 'merchant', 'active' => true, 'activated_at' => $originalActivatedAt,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->artisan('master:set-feature', ['module' => 'merchant', '--active' => '0'])->assertExitCode(0);

        $row = DB::table('tenant_feature_flags')->where('module_key', 'merchant')->first();
        $this->assertFalse((bool) $row->active);
        $this->assertSame($originalActivatedAt->toDateTimeString(), $row->activated_at);
    }

    public function test_triggers_an_immediate_status_report(): void
    {
        config(['services.portal.base_url' => 'https://portal.test', 'services.portal.token' => 'test-token']);
        Http::fake(['*' => Http::response(['status' => 'ok'], 200)]);

        $this->artisan('master:set-feature', ['module' => 'merchant', '--active' => '1'])->assertExitCode(0);

        Http::assertSent(fn ($request) => $request->url() === 'https://portal.test/api/banks/demo/feature-status');
    }
}
