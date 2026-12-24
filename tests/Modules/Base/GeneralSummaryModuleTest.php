<?php

namespace CoreBank\Master\Tests\Modules\Base;

use CoreBank\Master\Modules\Base\GeneralSummaryModule;
use CoreBank\Master\Modules\Base\Models\MerchantGeneralRetribusiType;
use CoreBank\Master\Modules\Base\Models\ReffBrand;
use CoreBank\Master\Modules\Base\Models\ReffGeneral;
use CoreBank\Master\Modules\Base\Models\ReffGeneralType;
use CoreBank\Master\Tests\TestCase;
use Illuminate\Support\Facades\DB;

class GeneralSummaryModuleTest extends TestCase
{
    public function test_declares_key_and_no_write_actions(): void
    {
        $module = new GeneralSummaryModule();

        $this->assertSame('summary_general', $module->key());
        $this->assertSame(
            ['create' => false, 'update' => false, 'delete' => false, 'export' => false, 'import' => false],
            $module->actions(),
        );
    }

    public function test_groups_per_merchant_and_joins_name_brand_from_reff_brand(): void
    {
        DB::table('merchants')->insert([
            'mid' => 'MID-1', 'name' => 'Toko Pasar A', 'status' => 'active',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        ReffGeneral::create(['general_id' => 1, 'keterangan' => 'Retribusi Pasar', 'type_retribusi' => 'common']);
        ReffGeneralType::create(['general_type_id' => 1, 'keterangan' => 'Kios']);
        $mtt = MerchantGeneralRetribusiType::create(['general_id' => 1, 'general_type_id' => 1]);
        ReffBrand::create(['id_brand' => 7, 'name_brand' => 'EDC Vendor X']);
        DB::table('devices')->insert([
            'serial_number' => 'SN-1', 'imei' => 'IMEI-1', 'device_brand_id' => 7,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $deviceId = DB::table('devices')->where('serial_number', 'SN-1')->value('id');

        DB::table('general_retribusi_transaction')->insert([
            ['transaction_id' => 'GRT-1', 'mid' => 'MID-1', 'tid' => 'TID-1', 'device_id' => $deviceId,
                'transaction_time' => now(), 'transaction_status_id' => 0,
                'created_at' => now(), 'updated_at' => now()],
            ['transaction_id' => 'GRT-2', 'mid' => 'MID-1', 'tid' => 'TID-1', 'device_id' => $deviceId,
                'transaction_time' => now(), 'transaction_status_id' => 5,
                'created_at' => now(), 'updated_at' => now()],
        ]);
        DB::table('general_retribusi_transaction_detail')->insert([
            ['transaction_id' => 'GRT-1', 'merchant_general_retribusi_type_id' => $mtt->id, 'qty' => 2, 'harga' => 5000,
                'created_at' => now(), 'updated_at' => now()],
            ['transaction_id' => 'GRT-2', 'merchant_general_retribusi_type_id' => $mtt->id, 'qty' => 1, 'harga' => 5000,
                'created_at' => now(), 'updated_at' => now()],
        ]);

        $row = (new GeneralSummaryModule())->baseQuery()->first();

        $this->assertSame('EDC Vendor X', $row->name_brand);
        $this->assertSame(1, (int) $row->qty_berhasil);
        $this->assertSame(10000.0, (float) $row->nominal_berhasil);
        $this->assertSame(1, (int) $row->qty_gagal);
    }
}
