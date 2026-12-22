<?php

namespace CoreBank\Master\Tests\Console\Commands;

use CoreBank\Master\Tests\TestCase;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class ReportFeatureStatusTest extends TestCase
{
    public function test_logs_warning_and_returns_success_when_portal_not_configured(): void
    {
        Http::fake();
        Log::shouldReceive('warning')->once();

        $this->artisan('master:report-status')->assertExitCode(0);

        Http::assertNothingSent();
    }

    public function test_sends_feature_flags_and_master_version_to_portal(): void
    {
        config(['services.portal.base_url' => 'https://portal.test', 'services.portal.token' => 'test-token']);
        DB::table('tenant_feature_flags')->insert([
            'module_key' => 'merchant', 'active' => true, 'activated_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        Http::fake(['*' => Http::response(['status' => 'ok'], 200)]);

        $this->artisan('master:report-status')->assertExitCode(0);

        Http::assertSent(function ($request) {
            return $request->url() === 'https://portal.test/api/banks/demo/feature-status'
                && $request['features']['merchant'] === true
                && $request->hasHeader('Authorization', 'Bearer test-token');
        });
    }

    public function test_logs_warning_and_does_not_throw_when_request_fails(): void
    {
        config(['services.portal.base_url' => 'https://portal.test', 'services.portal.token' => 'test-token']);
        Http::fake(fn () => throw new \Illuminate\Http\Client\ConnectionException('timeout'));
        Log::shouldReceive('warning')->once();

        $this->artisan('master:report-status')->assertExitCode(0);
    }

    public function test_logs_warning_and_returns_success_when_portal_responds_with_failure_status(): void
    {
        config(['services.portal.base_url' => 'https://portal.test', 'services.portal.token' => 'test-token']);
        Http::fake(['*' => Http::response(['error' => 'unauthorized'], 401)]);
        Log::shouldReceive('warning')->once();

        $this->artisan('master:report-status')->assertExitCode(0);
    }

    public function test_registers_itself_on_the_scheduler_every_fifteen_minutes(): void
    {
        $events = $this->app->make(Schedule::class)->events();

        $this->assertTrue(collect($events)->contains(
            fn ($event) => str_contains($event->command, 'report-status') && $event->expression === '*/15 * * * *'
        ));
    }
}
