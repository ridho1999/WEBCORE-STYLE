<?php

namespace CoreBank\Master\Tests\Modules\Base;

use CoreBank\Master\Modules\Base\Models\ConfigMap;
use CoreBank\Master\Modules\Base\SampahReportModule;
use CoreBank\Master\Tests\TestCase;
use Illuminate\Support\Facades\DB;

class SampahReportModuleTest extends TestCase
{
    public function test_declares_key_and_no_write_actions(): void
    {
        $module = new SampahReportModule();

        $this->assertSame('laporan_sampah', $module->key());
        $this->assertSame(
            ['create' => false, 'update' => false, 'delete' => false, 'export' => false, 'import' => false],
            $module->actions(),
        );
    }

    public function test_only_shows_tid_qris_for_qris_payment_type(): void
    {
        ConfigMap::create(['config_map_id' => 'id_brand_mobile', 'config_map_val' => '99']);

        DB::table('merchants')->insert([
            'mid' => 'MID-1', 'name' => 'Toko Sampah A', 'status' => 'active',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('devices')->insert([
            'serial_number' => 'SN-1', 'imei' => 'IMEI-1', 'device_brand_id' => 99,
            'tid_qris' => 'QR-1', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $deviceId = DB::table('devices')->where('serial_number', 'SN-1')->value('id');

        DB::table('waste_transaction')->insert([
            ['transaction_id' => 'WT-1', 'mid' => 'MID-1', 'tid' => 'TID-1', 'device_id' => $deviceId,
                'payment_type_id' => 4, 'amount' => 20000,
                'transaction_time' => now(), 'transaction_status_id' => 0,
                'created_at' => now(), 'updated_at' => now()],
            ['transaction_id' => 'WT-2', 'mid' => 'MID-1', 'tid' => 'TID-1', 'device_id' => $deviceId,
                'payment_type_id' => 1, 'amount' => 20000,
                'transaction_time' => now(), 'transaction_status_id' => 0,
                'created_at' => now(), 'updated_at' => now()],
        ]);

        $rows = (new SampahReportModule())->baseQuery()->orderBy('tt.transaction_id')->get();

        $this->assertSame('QR-1', $rows[0]->tid_qris);
        $this->assertSame('', $rows[1]->tid_qris);
        $this->assertSame('MOBILE', $rows[0]->name_brand);
    }
}
