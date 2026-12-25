<?php

namespace CoreBank\Master\Tests\Support;

use CoreBank\Master\Tests\TestCase;

/**
 * Guards the masking-coverage decision from the 2026-12-25 gap review:
 * `nik` (Merchant) was already masked; `account_number` was found to be a
 * genuine PII-adjacent column on six transaction/detail models (confirmed
 * via the report modules that select it: PumPoscaSummaryModule,
 * PumPosCaReportModule, TransferReportModule, PaymentReportModule,
 * PurchaseReportModule) but was not registered with sensitiveKeys() on any
 * of them. This is masking-only (display/export/audit scrubbing), not
 * encryption-at-rest — SensitiveCast was deliberately not added here, per
 * the user's explicit decision to keep this change small.
 */
class SensitiveKeysCoverageTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function modelProvider(): iterable
    {
        yield 'Merchant/nik' => ['CoreBank\\Master\\Modules\\Base\\Models\\Merchant', 'nik'];
        yield 'PosRewardDetail/account_number' => ['CoreBank\\Master\\Modules\\Base\\Models\\PosRewardDetail', 'account_number'];
        yield 'TransferTransaction/account_number' => ['CoreBank\\Master\\Modules\\Base\\Models\\TransferTransaction', 'account_number'];
        yield 'PaymentPlnTransaction/account_number' => ['CoreBank\\Master\\Modules\\Base\\Models\\PaymentPlnTransaction', 'account_number'];
        yield 'TaxTransaction/account_number' => ['CoreBank\\Master\\Modules\\Base\\Models\\TaxTransaction', 'account_number'];
        yield 'PaymentUnivTransaction/account_number' => ['CoreBank\\Master\\Modules\\Base\\Models\\PaymentUnivTransaction', 'account_number'];
        yield 'PurchaseTransaction/account_number' => ['CoreBank\\Master\\Modules\\Base\\Models\\PurchaseTransaction', 'account_number'];
    }

    /**
     * @dataProvider modelProvider
     */
    public function test_model_registers_the_expected_sensitive_key(string $modelClass, string $expectedKey): void
    {
        $this->assertTrue(class_exists($modelClass), "Model class {$modelClass} does not exist.");

        $model = new $modelClass();

        $this->assertTrue(
            method_exists($model, 'sensitiveKeys'),
            "{$modelClass} is expected to define sensitiveKeys()."
        );
        $this->assertContains(
            $expectedKey,
            $model->sensitiveKeys(),
            "{$modelClass}::sensitiveKeys() is expected to include '{$expectedKey}'."
        );
    }
}
