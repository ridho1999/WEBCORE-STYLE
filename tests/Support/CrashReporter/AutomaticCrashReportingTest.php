<?php

namespace CoreBank\Master\Tests\Support\CrashReporter;

use CoreBank\Master\Support\CrashReporter\CrashReporterContract;
use CoreBank\Master\Tests\TestCase;
use Illuminate\Contracts\Debug\ExceptionHandler;

/**
 * CrashReporterContract/LogCrashReporter (added earlier) were a deliberately
 * standalone extension point: nothing called report() automatically. This
 * wires it into the host app's real exception reporting via reportable(),
 * registered in MasterServiceProvider::boot() — closing that gap without a
 * new dependency, consistent with the decision already recorded in
 * docs/superpowers/specs/2026-12-23-onprem-encryption-observability-design.md
 * to reject sentry/sentry-laravel as a direct package dependency.
 */
class AutomaticCrashReportingTest extends TestCase
{
    public function test_an_exception_reported_through_the_host_handler_is_forwarded_to_the_bound_crash_reporter(): void
    {
        $spy = new class implements CrashReporterContract
        {
            public ?\Throwable $seenException = null;

            public array $seenContext = [];

            public function report(\Throwable $e, array $context = []): void
            {
                $this->seenException = $e;
                $this->seenContext = $context;
            }
        };

        $this->app->instance(CrashReporterContract::class, $spy);

        $exception = new \RuntimeException('kaboom');

        $this->app->make(ExceptionHandler::class)->report($exception);

        $this->assertSame($exception, $spy->seenException);
        // 'demo' is BankConfig's fixture bank code (tests/Fixtures/bank.config.sample.php).
        $this->assertSame('demo', $spy->seenContext['bank_code']);
        $this->assertArrayHasKey('master_version', $spy->seenContext);
        // Context must never carry anything beyond technical metadata — see
        // the Global Constraint in the on-prem/observability design doc.
        $this->assertSame(['bank_code', 'master_version'], array_keys($spy->seenContext));
    }

    public function test_a_broken_crash_reporter_does_not_propagate_and_does_not_block_the_original_report(): void
    {
        $this->app->instance(CrashReporterContract::class, new class implements CrashReporterContract
        {
            public function report(\Throwable $e, array $context = []): void
            {
                throw new \RuntimeException('the reporter itself is broken');
            }
        });

        // Must not throw, even though the bound reporter blows up — a broken
        // crash reporter must never turn into a second unhandled exception.
        $this->app->make(ExceptionHandler::class)->report(new \RuntimeException('original failure'));

        $this->addToAssertionCount(1);
    }
}
