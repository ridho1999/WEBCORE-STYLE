<?php

namespace CoreBank\Master\Tests\Modules\Base;

use CoreBank\Master\Modules\Base\MonitoringEdcModule;
use CoreBank\Master\Tests\TestCase;
use Illuminate\Support\Facades\DB;

class MonitoringEdcModuleTest extends TestCase
{
    public function test_key_and_actions(): void
    {
        $module = new MonitoringEdcModule();

        $this->assertSame('monitoring_edc', $module->key());
        $this->assertSame([
            'create' => false,
            'update' => false,
            'delete' => false,
            'export' => false,
            'import' => false,
        ], $module->actions());
    }

    public function test_computes_status_location_and_reason_per_ping_row(): void
    {
        $cabangId = DB::table('reff_cabang')->insertGetId([
            'name_cabang' => 'Cabang EDC', 'kode_cabang' => 'CAB-EDC',
            'jenis_cabang' => 'utama', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('merchants')->insert([
            'mid' => 'MID-EDC', 'name' => 'Toko EDC', 'cabang_id' => $cabangId,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $onlineDeviceId = DB::table('devices')->insertGetId([
            'serial_number' => 'SN-ONLINE', 'imei' => 'IMEI-ONLINE', 'merchant_mid' => 'MID-EDC',
            'reason' => null, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $offlineDeviceId = DB::table('devices')->insertGetId([
            'serial_number' => 'SN-OFFLINE', 'imei' => 'IMEI-OFFLINE', 'merchant_mid' => 'MID-EDC',
            'reason' => 'Merchant pindah lokasi', 'created_at' => now(), 'updated_at' => now(),
        ]);

        DB::table('device_ping')->insert([
            [
                'device_id' => $onlineDeviceId, 'last_ping' => now()->subMinutes(10),
                'lat' => -6.200000, 'lon' => 106.816666,
                'created_at' => now(), 'updated_at' => now(),
            ],
            [
                'device_id' => $offlineDeviceId, 'last_ping' => now()->subMinutes(120),
                'lat' => null, 'lon' => null,
                'created_at' => now(), 'updated_at' => now(),
            ],
        ]);

        $rows = (new MonitoringEdcModule())->baseQuery()->get();

        $this->assertCount(2, $rows);

        $online = $rows->firstWhere('sn', 'SN-ONLINE');
        $this->assertSame('Online', $online->status);
        $this->assertSame('-', $online->reason);
        $this->assertSame('CAB-EDC', $online->kode_cabang);
        $this->assertSame('Toko EDC', $online->merchant_nm);
        $this->assertSame('MID-EDC', $online->mid);
        $this->assertNotSame('-', $online->location);
        $this->assertStringContainsString(',', $online->location);

        $offline = $rows->firstWhere('sn', 'SN-OFFLINE');
        $this->assertSame('Offline', $offline->status);
        $this->assertSame('Merchant pindah lokasi', $offline->reason);
        $this->assertSame('-', $offline->location);
    }
}
