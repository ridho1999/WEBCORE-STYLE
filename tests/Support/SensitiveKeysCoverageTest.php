<?php

namespace CoreBank\Master\Tests\Support;

use CoreBank\Master\Tests\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Guards the masking-coverage decision from the 2026-12-25 gap review, and
 * its 2026-12-25 follow-up: `nik` (Merchant) was already masked;
 * `account_number` was found to be a genuine PII-adjacent column on six
 * transaction/detail models (confirmed via the report modules that select
 * it: PumPoscaSummaryModule, PumPosCaReportModule, TransferReportModule,
 * PaymentReportModule, PurchaseReportModule) but was not registered with
 * sensitiveKeys() on any of them. That first pass was masking-only
 * (display/export/audit scrubbing), not encryption-at-rest — SensitiveCast
 * was deliberately not added then, per the user's explicit decision to keep
 * that change small.
 *
 * The broader 2026-12-25 security review ("cek semua security nya, terutama
 * semua payload harus di encrypt") reopened that decision, and the user
 * authorized closing the gap despite the real-schema-width risk (these
 * tables are legacy/reused, not created by this package's own migrations —
 * see 2026_12_25_000003_widen_sensitive_pii_columns_to_text). All seven
 * fields now use SensitiveCast, mirroring Bank::tenant_db_pass.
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

        // 2026-12-26 audit finding: card_no (a real card PAN -- BIN-prefix
        // matching logic such as `card_no LIKE '627653%'` in
        // FeebasedMdrReportModule/FeeBasedMdrSummaryModule/MarketReportModule/
        // PurchaseReportModule/SaleReportModule proves it isn't a token) sits
        // on these same transaction tables and was displayed/exported fully
        // unmasked by PinpadReportModule, PinpadV2ReportModule,
        // SaleReportModule, PaymentReportModule, and SamsatV2ReportModule --
        // more severe than the account_number/nik gap, since this is
        // PCI-scoped data. Masking-only here, deliberately NOT SensitiveCast:
        // the BIN-prefix LIKE matching above runs as raw SQL directly against
        // this column, which real encryption would break outright (ciphertext
        // has no relation to the plaintext's prefix). See the design note
        // left with the user about this trade-off.
        yield 'PinTransaction/card_no' => ['CoreBank\\Master\\Modules\\Base\\Models\\PinTransaction', 'card_no'];
        yield 'TransferTransaction/card_no' => ['CoreBank\\Master\\Modules\\Base\\Models\\TransferTransaction', 'card_no'];
        yield 'PaymentPlnTransaction/card_no' => ['CoreBank\\Master\\Modules\\Base\\Models\\PaymentPlnTransaction', 'card_no'];
        yield 'TaxTransaction/card_no' => ['CoreBank\\Master\\Modules\\Base\\Models\\TaxTransaction', 'card_no'];
        yield 'PaymentUnivTransaction/card_no' => ['CoreBank\\Master\\Modules\\Base\\Models\\PaymentUnivTransaction', 'card_no'];
        yield 'PurchaseTransaction/card_no' => ['CoreBank\\Master\\Modules\\Base\\Models\\PurchaseTransaction', 'card_no'];
        yield 'GeneralRetribusiTransaction/card_no' => ['CoreBank\\Master\\Modules\\Base\\Models\\GeneralRetribusiTransaction', 'card_no'];
        yield 'ParkTransaction/card_no' => ['CoreBank\\Master\\Modules\\Base\\Models\\ParkTransaction', 'card_no'];
        yield 'PasarTransaction/card_no' => ['CoreBank\\Master\\Modules\\Base\\Models\\PasarTransaction', 'card_no'];
        yield 'WasteTransaction/card_no' => ['CoreBank\\Master\\Modules\\Base\\Models\\WasteTransaction', 'card_no'];
        yield 'TicketTransaction/card_no' => ['CoreBank\\Master\\Modules\\Base\\Models\\TicketTransaction', 'card_no'];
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

    /**
     * @return iterable<string, array{string, string, string, array<string, mixed>}>
     */
    public static function encryptedColumnProvider(): iterable
    {
        // [modelClass, table, column, extra required attributes a row needs]
        yield 'Merchant/nik' => [
            'CoreBank\\Master\\Modules\\Base\\Models\\Merchant', 'merchants', 'nik',
            ['mid' => 'M900', 'name' => 'Toko Aman', 'status' => 'active'],
        ];
        yield 'PosRewardDetail/account_number' => [
            'CoreBank\\Master\\Modules\\Base\\Models\\PosRewardDetail', 'pos_reward_detail', 'account_number', [],
        ];
        yield 'TransferTransaction/account_number' => [
            'CoreBank\\Master\\Modules\\Base\\Models\\TransferTransaction', 'transfer_transaction', 'account_number',
            ['transaction_id' => 'TRX-TRF-1', 'transaction_time' => '2026-12-25 00:00:00'],
        ];
        yield 'PaymentPlnTransaction/account_number' => [
            'CoreBank\\Master\\Modules\\Base\\Models\\PaymentPlnTransaction', 'payment_pln_transaction', 'account_number',
            ['transaction_id' => 'TRX-PLN-1', 'transaction_time' => '2026-12-25 00:00:00'],
        ];
        yield 'TaxTransaction/account_number' => [
            'CoreBank\\Master\\Modules\\Base\\Models\\TaxTransaction', 'tax_transaction', 'account_number',
            ['transaction_id' => 'TRX-TAX-1', 'transaction_time' => '2026-12-25 00:00:00'],
        ];
        yield 'PaymentUnivTransaction/account_number' => [
            'CoreBank\\Master\\Modules\\Base\\Models\\PaymentUnivTransaction', 'payment_univ_transaction', 'account_number',
            ['transaction_id' => 'TRX-UNIV-1', 'transaction_time' => '2026-12-25 00:00:00'],
        ];
        yield 'PurchaseTransaction/account_number' => [
            'CoreBank\\Master\\Modules\\Base\\Models\\PurchaseTransaction', 'purchase_transaction', 'account_number',
            ['transaction_id' => 'TRX-PUR-1', 'transaction_time' => '2026-12-25 00:00:00'],
        ];
    }

    /**
     * @dataProvider encryptedColumnProvider
     * @param array<string, mixed> $extraAttributes
     */
    public function test_model_encrypts_the_expected_column_at_rest(
        string $modelClass,
        string $table,
        string $column,
        array $extraAttributes
    ): void {
        $plain = 'PLAINTEXT-' . Str::random(8);

        $model = $modelClass::create([...$extraAttributes, $column => $plain]);

        $raw = DB::table($table)->where('id', $model->id)->value($column);
        $this->assertNotSame(
            $plain,
            $raw,
            "{$modelClass}::{$column} is expected to be encrypted at rest, not stored as plaintext."
        );
        $this->assertStringNotContainsString(
            $plain,
            (string) $raw,
            "{$modelClass}::{$column}'s stored value must not contain the plaintext."
        );

        $fresh = $modelClass::find($model->id);
        $this->assertSame(
            $plain,
            $fresh->{$column},
            "{$modelClass}::{$column} is expected to decrypt back to the original value via SensitiveCast."
        );
    }
}
