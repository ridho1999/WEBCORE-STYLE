<?php

namespace CoreBank\Master\Tests\Support;

use CoreBank\Master\Support\Auditable;
use CoreBank\Master\Tests\TestCase;

/**
 * Guards the coverage decision from the 2026-12-25 audit-trail gap review:
 * every business-meaningful transactional/billing model should carry
 * Auditable, so that a future PR that quietly drops the trait (or adds a
 * new transactional model without it) fails this test rather than silently
 * shipping an unaudited write path.
 *
 * Deliberately excluded (not covered here): pure global reference/lookup
 * catalogs (Reff*), ConfigMap (read far more than written), Event and
 * DevicePing (high-volume log/telemetry streams, not mutable business
 * state), and AuditLog itself (self-referential).
 */
class AuditableCoverageTest extends TestCase
{
    private const EXPECTED_AUDITABLE_MODELS = [
        'BillingDetail',
        'EpajakTransaction',
        'GeneralRetribusiCheckoutBatch',
        'GeneralRetribusiTransaction',
        'GeneralRetribusiTransactionCheckout',
        'GeneralRetribusiTransactionDetail',
        'HunianTransaksi',
        'MerchantGeneralRetribusiType',
        'MerchantTicketType',
        'ParkMembership',
        'ParkTransaction',
        'PasarBilling',
        'PasarTransaction',
        'PaymentPlnTransaction',
        'PaymentUnivTransaction',
        'PinTransaction',
        'PosReward',
        'PosRewardDetail',
        'ProductGroup',
        'PurchaseTransaction',
        'SamsatTaxTransactionDetail',
        'Service',
        'TaxTransaction',
        'TicketTransaction',
        'TicketTransactionDetail',
        'Toko',
        'Transaction',
        'TransferTransaction',
        'WasteBilling',
        'WasteMember',
        'WasteTransaction',
    ];

    /**
     * @return iterable<string, array{string}>
     */
    public static function auditableModelProvider(): iterable
    {
        foreach (self::EXPECTED_AUDITABLE_MODELS as $model) {
            yield $model => [$model];
        }
    }

    /**
     * @dataProvider auditableModelProvider
     */
    public function test_model_uses_auditable_trait(string $modelClassName): void
    {
        $class = 'CoreBank\\Master\\Modules\\Base\\Models\\'.$modelClassName;

        $this->assertTrue(class_exists($class), "Model class {$class} does not exist.");
        $this->assertContains(
            Auditable::class,
            class_uses_recursive($class),
            "{$class} is expected to use the Auditable trait but does not."
        );
    }
}
