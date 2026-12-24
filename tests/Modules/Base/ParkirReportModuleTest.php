<?php

namespace CoreBank\Master\Tests\Modules\Base;

use CoreBank\Master\Modules\Base\Models\ConfigMap;
use CoreBank\Master\Modules\Base\Models\ReffParkType;
use CoreBank\Master\Modules\Base\ParkirReportModule;
use CoreBank\Master\Tests\TestCase;
use Illuminate\Support\Facades\DB;

class ParkirReportModuleTest extends TestCase
{
    public function test_declares_key_and_no_write_actions(): void
    {
        $module = new ParkirReportModule();

        $this->assertSame('laporan_parkir', $module->key());
        $this->assertSame(
            ['create' => false, 'update' => false, 'delete' => false, 'export' => false, 'import' => false],
            $module->actions(),
        );
    }

    public function test_joins_merchant_park_type_vehicle_type_and_device_brand(): void
    {
        ConfigMap::create(['config_map_id' => 'id_brand_mobile', 'config_map_val' => '99']);

        DB::table('merchants')->insert([
            'mid' => 'MID-1', 'name' => 'Toko Parkir A', 'status' => 'active',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        ReffParkType::create(['park_type_id' => 1, 'park_type_nm' => 'Parkir Harian']);
        DB::table('reff_vehicle_type')->insert([
            'name' => 'Mobil', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $vehicleTypeId = DB::table('reff_vehicle_type')->where('name', 'Mobil')->value('id');
        DB::table('devices')->insert([
            'serial_number' => 'SN-1', 'imei' => 'IMEI-1', 'device_brand_id' => 99,
            'tid_qris' => 'QR-1', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $deviceId = DB::table('devices')->where('serial_number', 'SN-1')->value('id');

        DB::table('park_transaction')->insert([
            'transaction_id' => 'PARK-1', 'mid' => 'MID-1', 'tid' => 'TID-1',
            'device_id' => $deviceId, 'park_type' => 1, 'vehicle_type_id' => $vehicleTypeId,
            'payment_type_id' => 1, 'amount' => 5000, 'penalty_amount' => 0,
            'transaction_time' => now(), 'transaction_status_id' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $row = (new ParkirReportModule())->baseQuery()->first();

        $this->assertSame('Toko Parkir A', $row->merchant_nm);
        $this->assertSame('Parkir Harian', $row->park_type_nm);
        $this->assertSame('Mobil', $row->vehicle_type_nm);
        $this->assertSame('MOBILE', $row->name_brand);
    }
}
