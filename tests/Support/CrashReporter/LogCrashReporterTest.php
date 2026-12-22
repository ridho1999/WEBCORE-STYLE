<?php

namespace CoreBank\Master\Tests\Support\CrashReporter;

use CoreBank\Master\Support\CrashReporter\CrashReporterContract;
use CoreBank\Master\Support\CrashReporter\LogCrashReporter;
use CoreBank\Master\Tests\TestCase;
use Illuminate\Support\Facades\Log;

class LogCrashReporterTest extends TestCase
{
    public function test_report_writes_structured_json_to_the_crash_channel(): void
    {
        // Illuminate\Log\LogManager::channel() has no return-type hint, so a bare
        // Log::spy() resolves it to null (Mockery can't infer a fluent return) and
        // ->error() on null fatals. Stub channel() to return the spy itself so the
        // chained call stays executable while shouldHaveReceived still verifies it.
        Log::spy();
        Log::shouldReceive('channel')->with('crash')->andReturnSelf();

        (new LogCrashReporter())->report(new \RuntimeException('boom'), ['bank_code' => 'demo', 'master_version' => '1.1.0']);

        Log::shouldHaveReceived('channel')->with('crash')->once();
    }

    public function test_report_includes_exception_class_message_and_context_in_the_payload(): void
    {
        $captured = null;
        Log::partialMock();
        Log::shouldReceive('channel')->with('crash')->andReturnSelf();
        Log::shouldReceive('error')->once()->with(\Mockery::on(function ($message) use (&$captured) {
            $captured = json_decode($message, true);

            return true;
        }));

        (new LogCrashReporter())->report(new \RuntimeException('boom'), ['bank_code' => 'demo']);

        $this->assertSame(\RuntimeException::class, $captured['exception']);
        $this->assertSame('boom', $captured['message']);
        $this->assertSame('demo', $captured['context']['bank_code']);
        $this->assertArrayHasKey('trace', $captured);
    }

    public function test_binding_resolves_the_default_implementation(): void
    {
        $this->assertInstanceOf(LogCrashReporter::class, $this->app->make(CrashReporterContract::class));
    }
}
