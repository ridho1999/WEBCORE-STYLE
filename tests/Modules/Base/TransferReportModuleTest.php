<?php

namespace CoreBank\Master\Tests\Modules\Base;

use CoreBank\Master\Modules\Base\Models\ReffBank;
use CoreBank\Master\Modules\Base\Models\Service;
use CoreBank\Master\Modules\Base\Models\TransferTransaction;
use CoreBank\Master\Modules\Base\TransferReportModule;
use CoreBank\Master\Tests\TestCase;

class TransferReportModuleTest extends TestCase
{
    public function test_declares_key_and_no_write_actions(): void
    {
        $module = new TransferReportModule();

        $this->assertSame('laporan_transfer', $module->key());
        $this->assertSame(
            ['create' => false, 'update' => false, 'delete' => false, 'export' => false, 'import' => false],
            $module->actions(),
        );
    }

    public function test_includes_both_transfer_and_antarbank_service_groups_and_resolves_bank_name(): void
    {
        ReffBank::create(['bank_code' => '014', 'bank_name' => 'Bank BCA']);
        Service::create(['service_id' => 'SVC-TRF', 'service_group' => 'transfer']);
        Service::create(['service_id' => 'SVC-ANTARBANK', 'service_group' => 'antarbank']);
        Service::create(['service_id' => 'SVC-OTHER', 'service_group' => 'lainnya']);

        TransferTransaction::create([
            'transaction_id' => 'TT-1', 'service_id' => 'SVC-TRF', 'bank_code' => '014',
            'dest_acct_no' => '1234567890', 'dest_name' => 'Budi', 'amount' => 50000,
            'transaction_time' => now(), 'transaction_status_id' => 0,
        ]);
        TransferTransaction::create([
            'transaction_id' => 'TT-2', 'service_id' => 'SVC-ANTARBANK', 'bank_code' => '014',
            'amount' => 75000, 'transaction_time' => now(), 'transaction_status_id' => 0,
        ]);
        TransferTransaction::create([
            'transaction_id' => 'TT-3', 'service_id' => 'SVC-OTHER',
            'amount' => 10000, 'transaction_time' => now(), 'transaction_status_id' => 0,
        ]);

        $rows = (new TransferReportModule())->baseQuery()->orderBy('id')->get();

        $this->assertCount(2, $rows);
        $this->assertSame('Bank BCA', $rows->first()->bank_name);
        $this->assertSame('Budi', $rows->first()->dest_name);
    }
}
