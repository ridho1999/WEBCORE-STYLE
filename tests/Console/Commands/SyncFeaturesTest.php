<?php

namespace CoreBank\Master\Tests\Console\Commands;

use CoreBank\Master\Tests\TestCase;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class SyncFeaturesTest extends TestCase
{
    public function test_logs_warning_and_returns_success_when_portal_not_configured(): void
    {
        Http::fake();
        Log::shouldReceive('warning')->once();

        $this->artisan('master:sync-features')->assertExitCode(0);

        Http::assertNothingSent();
    }

    public function test_activates_a_module_the_portal_wants_active_and_reports_status(): void
    {
        config(['services.portal.base_url' => 'https://portal.test', 'services.portal.token' => 'test-token']);
        Http::fake([
            'portal.test/api/banks/demo/desired-features' => Http::response(['desired_features' => ['merchant' => true]], 200),
            'portal.test/api/banks/demo/feature-status' => Http::response(['status' => 'ok'], 200),
        ]);

        $this->artisan('master:sync-features')->assertExitCode(0);

        $row = DB::table('tenant_feature_flags')->where('module_key', 'merchant')->first();
        $this->assertTrue((bool) $row->active);
        $this->assertNotNull($row->activated_at);
        Http::assertSent(fn ($request) => str_contains($request->url(), '/desired-features'));
        Http::assertSent(fn ($request) => str_contains($request->url(), '/feature-status'));
    }

    public function test_deactivates_a_module_the_portal_wants_inactive(): void
    {
        config(['services.portal.base_url' => 'https://portal.test', 'services.portal.token' => 'test-token']);
        $originalActivatedAt = now()->subDays(3);
        DB::table('tenant_feature_flags')->insert([
            'module_key' => 'merchant', 'active' => true, 'activated_at' => $originalActivatedAt,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        Http::fake([
            'portal.test/api/banks/demo/desired-features' => Http::response(['desired_features' => ['merchant' => false]], 200),
            'portal.test/api/banks/demo/feature-status' => Http::response(['status' => 'ok'], 200),
        ]);

        $this->artisan('master:sync-features')->assertExitCode(0);

        $row = DB::table('tenant_feature_flags')->where('module_key', 'merchant')->first();
        $this->assertFalse((bool) $row->active);
        $this->assertSame($originalActivatedAt->toDateTimeString(), $row->activated_at);
    }

    public function test_reactivating_an_already_active_module_preserves_original_activated_at(): void
    {
        config(['services.portal.base_url' => 'https://portal.test', 'services.portal.token' => 'test-token']);
        $originalActivatedAt = now()->subDays(3);
        DB::table('tenant_feature_flags')->insert([
            'module_key' => 'merchant', 'active' => false, 'activated_at' => $originalActivatedAt,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        Http::fake([
            'portal.test/api/banks/demo/desired-features' => Http::response(['desired_features' => ['merchant' => true]], 200),
            'portal.test/api/banks/demo/feature-status' => Http::response(['status' => 'ok'], 200),
        ]);

        $this->artisan('master:sync-features')->assertExitCode(0);

        $row = DB::table('tenant_feature_flags')->where('module_key', 'merchant')->first();
        $this->assertNotSame($originalActivatedAt->toDateTimeString(), $row->activated_at);
    }

    public function test_does_not_report_status_when_nothing_changed(): void
    {
        config(['services.portal.base_url' => 'https://portal.test', 'services.portal.token' => 'test-token']);
        DB::table('tenant_feature_flags')->insert([
            'module_key' => 'merchant', 'active' => true, 'activated_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        Http::fake([
            'portal.test/api/banks/demo/desired-features' => Http::response(['desired_features' => ['merchant' => true]], 200),
        ]);

        $this->artisan('master:sync-features')->assertExitCode(0);

        Http::assertNotSent(fn ($request) => str_contains($request->url(), '/feature-status'));
    }

    public function test_logs_warning_and_does_not_throw_when_fetch_fails(): void
    {
        config(['services.portal.base_url' => 'https://portal.test', 'services.portal.token' => 'test-token']);
        Http::fake(fn () => throw new \Illuminate\Http\Client\ConnectionException('timeout'));
        Log::shouldReceive('warning')->once();

        $this->artisan('master:sync-features')->assertExitCode(0);
    }

    public function test_logs_warning_and_returns_success_when_portal_responds_with_failure_status(): void
    {
        config(['services.portal.base_url' => 'https://portal.test', 'services.portal.token' => 'test-token']);
        Http::fake(['*' => Http::response(['error' => 'unauthorized'], 401)]);
        Log::shouldReceive('warning')->once();

        $this->artisan('master:sync-features')->assertExitCode(0);
    }

    public function test_registers_itself_on_the_scheduler_every_fifteen_minutes(): void
    {
        $events = $this->app->make(Schedule::class)->events();

        $this->assertTrue(collect($events)->contains(
            fn ($event) => str_contains($event->command, 'sync-features') && $event->expression === '*/15 * * * *'
        ));
    }
}
