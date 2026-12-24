<?php

namespace CoreBank\Master\Tests\Modules\Base;

use CoreBank\Master\Modules\Base\InventoryReportModule;
use CoreBank\Master\Tests\TestCase;
use Illuminate\Support\Facades\DB;

class InventoryReportModuleTest extends TestCase
{
    public function test_key_and_actions(): void
    {
        $module = new InventoryReportModule();

        $this->assertSame('laporan_inventory', $module->key());
        $this->assertSame([
            'create' => false,
            'update' => false,
            'delete' => false,
            'export' => false,
            'import' => false,
        ], $module->actions());
    }

    public function test_lists_every_device_with_brand_merchant_and_cabang(): void
    {
        $brandId = DB::table('device_brands')->insertGetId([
            'name' => 'Verifone', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $cabangId = DB::table('reff_cabang')->insertGetId([
            'name_cabang' => 'Cabang Inventory', 'kode_cabang' => 'CAB-INV',
            'jenis_cabang' => 'utama', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('merchants')->insert([
            'mid' => 'MID-INV', 'name' => 'Toko Inventory', 'cabang_id' => $cabangId,
            'nmid' => 'NMID-INV', 'created_at' => now(), 'updated_at' => now(),
        ]);

        // Device terpasang penuh (brand, merchant, tid_qris semua terisi).
        DB::table('devices')->insert([
            'serial_number' => 'SN-FULL', 'imei' => 'IMEI-FULL', 'device_brand_id' => $brandId,
            'model' => 'VX675', 'terminal_id' => 'TID-FULL', 'merchant_mid' => 'MID-INV',
            'tid_qris' => 'QRIS-FULL', 'created_at' => now(), 'updated_at' => now(),
        ]);

        // Device belum terpasang ke merchant mana pun (mid null) -- harus
        // tetap tampil, dengan fallback '-' di semua kolom turunan merchant.
        DB::table('devices')->insert([
            'serial_number' => 'SN-UNASSIGNED', 'imei' => 'IMEI-UNASSIGNED', 'device_brand_id' => $brandId,
            'model' => 'VX675', 'terminal_id' => null, 'merchant_mid' => null,
            'tid_qris' => null, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $rows = (new InventoryReportModule())->baseQuery()->get();

        $this->assertCount(2, $rows);

        $full = $rows->firstWhere('sn', 'SN-FULL');
        $this->assertSame('IMEI-FULL', $full->imei);
        $this->assertSame('Verifone', $full->name_brand);
        $this->assertSame('TID-FULL', $full->tid);
        $this->assertSame('QRIS-FULL', $full->tid_qris);
        $this->assertSame('MID-INV', $full->mid);
        $this->assertSame('Toko Inventory', $full->merchant_nm);
        $this->assertSame('NMID-INV', $full->nmid);
        $this->assertSame('CAB-INV', $full->kode_cabang);
        $this->assertSame('Cabang Inventory', $full->name_cabang);

        $unassigned = $rows->firstWhere('sn', 'SN-UNASSIGNED');
        $this->assertSame('-', $unassigned->tid);
        $this->assertSame('-', $unassigned->tid_qris);
        $this->assertSame('-', $unassigned->mid);
        $this->assertSame('-', $unassigned->merchant_nm);
        $this->assertSame('-', $unassigned->nmid);
        $this->assertSame('-', $unassigned->kode_cabang);
        $this->assertSame('-', $unassigned->name_cabang);

        // Device dengan mid null harus tampil TERAKHIR di antara device
        // brand yang sama (urutan: brand -> mid null terakhir -> sn),
        // sesuai urutan source lama.
        $this->assertSame('SN-FULL', $rows->first()->sn);
        $this->assertSame('SN-UNASSIGNED', $rows->last()->sn);
    }
}
