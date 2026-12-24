<?php

namespace CoreBank\Master\Tests\Modules\Base;

use CoreBank\Master\Modules\Base\StatusMerchantReportModule;
use CoreBank\Master\Tests\TestCase;
use Illuminate\Support\Facades\DB;

class StatusMerchantReportModuleTest extends TestCase
{
    public function test_key_and_actions(): void
    {
        $module = new StatusMerchantReportModule();

        $this->assertSame('laporan_status_merchant', $module->key());
        $this->assertSame([
            'create' => false,
            'update' => false,
            'delete' => false,
            'export' => false,
            'import' => false,
        ], $module->actions());
    }

    public function test_computes_daily_monthly_rerata_amount_and_status_bucket(): void
    {
        $cabangId = DB::table('reff_cabang')->insertGetId([
            'name_cabang' => 'Cabang Status', 'kode_cabang' => 'CAB-STATUS',
            'jenis_cabang' => 'utama', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('merchants')->insert([
            'mid' => 'MID-STATUS', 'name' => 'Toko Status', 'cabang_id' => $cabangId,
            'created_at' => now()->subYear(), 'close_at' => null,
            'updated_at' => now(),
        ]);
        DB::table('devices')->insert([
            'serial_number' => 'SN-STATUS', 'imei' => 'IMEI-STATUS', 'merchant_mid' => 'MID-STATUS',
            'terminal_id' => 'TID-STATUS', 'model' => 'EDC-X1',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $deviceId = DB::table('devices')->where('serial_number', 'SN-STATUS')->value('id');

        // reff_transaksi_parameter -- TIDAK disilangkan (lihat doc-comment
        // modul): pesimis=100, ratarata=200, optimis=300.
        DB::table('reff_transaksi_parameter')->insert([
            ['name_parameter' => 'pesimis', 'fee_parameter' => 100, 'created_at' => now(), 'updated_at' => now()],
            ['name_parameter' => 'ratarata', 'fee_parameter' => 200, 'created_at' => now(), 'updated_at' => now()],
            ['name_parameter' => 'optimis', 'fee_parameter' => 300, 'created_at' => now(), 'updated_at' => now()],
        ]);

        $month = now()->month;

        // Omzet rata-rata tahun berjalan harus 250 (>=200 dan <300 -> RATA-RATA).
        // Memakai kemarin (bukan "now()") untuk DATE(...) BETWEEN tahun berjalan
        // supaya tidak jatuh di luar rentang startOfYear..today kalau hari ini
        // adalah 1 Januari (tidak ada bug "hari ini terkecualikan" di sini --
        // beda dengan RekapSummaryModule -- tapi tetap aman dipakai kemarin).
        DB::table('transaction')->insert([
            'transaction_id' => 'TX-STATUS', 'mid' => 'MID-STATUS', 'device_id' => $deviceId,
            'transaction_status_id' => 0, 'amount' => 250 * $month, 'transaction_time' => now()->subDay(),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $rows = (new StatusMerchantReportModule())->baseQuery()->get();

        $this->assertCount(1, $rows);
        $row = $rows->first();

        $this->assertSame('CAB-STATUS', $row->kode_cabang);
        $this->assertSame('Cabang Status', $row->name_cabang);
        $this->assertSame('TID-STATUS', $row->tid);
        $this->assertSame('MID-STATUS', $row->mid);
        $this->assertSame('Toko Status', $row->merchant_nm);
        $this->assertSame('EDC-X1', $row->model);
        $this->assertSame(250.0, (float) $row->amount_rerata);
        $this->assertSame('RATA-RATA', $row->status);
    }

    public function test_filters_by_merchant_mid(): void
    {
        $cabangId = DB::table('reff_cabang')->insertGetId([
            'name_cabang' => 'Cabang A', 'kode_cabang' => 'CAB-A',
            'jenis_cabang' => 'utama', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('merchants')->insert([
            ['mid' => 'MID-A', 'name' => 'Toko A', 'cabang_id' => $cabangId, 'created_at' => now(), 'updated_at' => now()],
            ['mid' => 'MID-B', 'name' => 'Toko B', 'cabang_id' => $cabangId, 'created_at' => now(), 'updated_at' => now()],
        ]);

        $rows = (new StatusMerchantReportModule())->baseQuery()
            ->where('mid', 'like', '%MID-A%')
            ->get();

        $this->assertCount(1, $rows);
        $this->assertSame('MID-A', $rows->first()->mid);
    }
}
