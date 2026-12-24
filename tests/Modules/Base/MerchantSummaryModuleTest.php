<?php

namespace CoreBank\Master\Tests\Modules\Base;

use CoreBank\Master\Modules\Base\MerchantSummaryModule;
use CoreBank\Master\Modules\Base\Models\ConfigMap;
use CoreBank\Master\Modules\Base\Models\DeviceBrand;
use CoreBank\Master\Modules\Base\Models\Service;
use CoreBank\Master\Modules\Base\Models\TransferTransaction;
use CoreBank\Master\Tests\TestCase;
use Illuminate\Support\Facades\DB;

class MerchantSummaryModuleTest extends TestCase
{
    public function test_declares_key_and_no_write_actions(): void
    {
        $module = new MerchantSummaryModule();

        $this->assertSame('summary_merchant', $module->key());
        $this->assertSame(
            ['create' => false, 'update' => false, 'delete' => false, 'export' => false, 'import' => false],
            $module->actions(),
        );
    }

    public function test_aggregates_sale_transactions_and_computes_success_rate(): void
    {
        Service::create(['service_id' => 'SVC-SALE', 'service_group' => 'sale']);
        Service::create(['service_id' => 'SVC-OTHER', 'service_group' => 'lainnya']);

        $brand = DeviceBrand::create(['name' => 'Verifone']);
        ConfigMap::create(['config_map_id' => 'id_brand_mobile', 'config_map_val' => (string) $brand->id]);

        $deviceId = DB::table('devices')->insertGetId([
            'serial_number' => 'SN-1', 'imei' => '123456789012345', 'device_brand_id' => $brand->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('merchants')->insert([
            'mid' => 'MID-1', 'name' => 'Toko A', 'status' => 'active',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        TransferTransaction::create(['transaction_id' => 'TT-1', 'mid' => 'MID-1', 'tid' => 'TID-1', 'device_id' => $deviceId, 'service_id' => 'SVC-SALE', 'amount' => 10000, 'transaction_time' => now(), 'transaction_status_id' => 0]);
        TransferTransaction::create(['transaction_id' => 'TT-2', 'mid' => 'MID-1', 'tid' => 'TID-1', 'device_id' => $deviceId, 'service_id' => 'SVC-SALE', 'amount' => 20000, 'transaction_time' => now(), 'transaction_status_id' => 1]);
        // Bukan "sale" -- tidak boleh ikut.
        TransferTransaction::create(['transaction_id' => 'TT-3', 'mid' => 'MID-1', 'tid' => 'TID-1', 'device_id' => $deviceId, 'service_id' => 'SVC-OTHER', 'amount' => 99999, 'transaction_time' => now(), 'transaction_status_id' => 0]);

        $row = (new MerchantSummaryModule())->baseQuery()->first();

        $this->assertSame(2, (int) $row->jml_total);
        $this->assertSame(30000.0, (float) $row->nominal_total);
        $this->assertEqualsWithDelta(50.0, (float) $row->transaksi_berhasil_persen, 0.01);
        $this->assertSame('Mobile', $row->name_brand);
    }
}
