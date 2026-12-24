<?php

namespace CoreBank\Master\Tests\Modules\Base;

use CoreBank\Master\Modules\Base\Models\ConfigMap;
use CoreBank\Master\Modules\Base\Models\Service;
use CoreBank\Master\Modules\Base\Models\TransferTransaction;
use CoreBank\Master\Modules\Base\SaleReportModule;
use CoreBank\Master\Tests\TestCase;

class SaleReportModuleTest extends TestCase
{
    public function test_declares_key_and_no_write_actions(): void
    {
        $module = new SaleReportModule();

        $this->assertSame('laporan_sale', $module->key());
        $this->assertSame(
            ['create' => false, 'update' => false, 'delete' => false, 'export' => false, 'import' => false],
            $module->actions(),
        );
    }

    public function test_only_includes_sale_service_group_and_classifies_tipe_bayar(): void
    {
        ConfigMap::create(['config_map_id' => 'bin_kredit_kkpd', 'config_map_val' => '111111']);
        ConfigMap::create(['config_map_id' => 'bin_ntt', 'config_map_val' => '456789']);
        ConfigMap::create(['config_map_id' => 'qris_ntt', 'config_map_val' => 'NTT01']);

        Service::create(['service_id' => 'SVC-SALE', 'service_name' => 'Sale', 'service_group' => 'sale']);
        Service::create(['service_id' => 'SVC-OTHER', 'service_name' => 'Lainnya', 'service_group' => 'lainnya']);

        TransferTransaction::create([
            'transaction_id' => 'TT-1', 'service_id' => 'SVC-SALE', 'card_no' => '4567891234',
            'amount' => 10000, 'transaction_time' => now(), 'transaction_status_id' => 0,
        ]);
        // Service bukan "sale" -- tidak boleh ikut.
        TransferTransaction::create([
            'transaction_id' => 'TT-2', 'service_id' => 'SVC-OTHER', 'card_no' => '4567891234',
            'amount' => 10000, 'transaction_time' => now(), 'transaction_status_id' => 0,
        ]);

        $rows = (new SaleReportModule())->baseQuery()->get();

        $this->assertCount(1, $rows);
        $this->assertSame('Transaksi On Us', $rows->first()->tipe_bayar);
    }

    public function test_row_carries_real_primary_key_as_id(): void
    {
        Service::create(['service_id' => 'SVC-SALE', 'service_group' => 'sale']);
        $tt = TransferTransaction::create([
            'transaction_id' => 'TT-1', 'service_id' => 'SVC-SALE', 'card_no' => '0000000000',
            'amount' => 1, 'transaction_time' => now(), 'transaction_status_id' => 0,
        ]);

        $row = (new SaleReportModule())->baseQuery()->first();

        $this->assertSame($tt->id, $row->id);
    }
}
