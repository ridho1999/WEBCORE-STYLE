<?php

namespace CoreBank\Master\Tests\Modules\Base;

use CoreBank\Master\Modules\Base\EpajakReportModule;
use CoreBank\Master\Tests\TestCase;
use Illuminate\Support\Facades\DB;

class EpajakReportModuleTest extends TestCase
{
    public function test_declares_key_and_no_write_actions(): void
    {
        $module = new EpajakReportModule();

        $this->assertSame('laporan_epajak', $module->key());
        $this->assertSame(
            ['create' => false, 'update' => false, 'delete' => false, 'export' => false, 'import' => false],
            $module->actions(),
        );
    }

    public function test_extracts_nomor_sptpd_from_json_and_marks_berhasil(): void
    {
        DB::table('merchants')->insert([
            'mid' => 'MID-1', 'name' => 'Toko Pajak A', 'status' => 'active',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        DB::table('epajak_transaction')->insert([
            'transaction_id' => 'EPJK-1', 'mid' => 'MID-1', 'tid' => 'TID-1',
            'resp_inquiry_json' => json_encode(['Nomor' => 'SPTPD-999']),
            'resp_pokok_pajak' => 100000, 'resp_pokok_opsen' => 5000, 'resp_jumlah_bayar' => 105000,
            'req_kode_daerah' => 'KAB-01', 'req_kode_daerah_nm' => 'Kabupaten Satu',
            'transaction_time' => now(), 'transaction_status_id' => 0, 'kalteng_sync_status' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $row = (new EpajakReportModule())->baseQuery()->first();

        $this->assertSame('SPTPD-999', $row->nomor_sptpd);
        $this->assertSame('BERHASIL', $row->status);
    }

    public function test_marks_tertunda_when_not_yet_synced(): void
    {
        DB::table('merchants')->insert([
            'mid' => 'MID-2', 'name' => 'Toko Pajak B', 'status' => 'active',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        DB::table('epajak_transaction')->insert([
            'transaction_id' => 'EPJK-2', 'mid' => 'MID-2', 'tid' => 'TID-2',
            'resp_inquiry_json' => json_encode(['Nomor' => 'SPTPD-1000']),
            'transaction_time' => now(), 'transaction_status_id' => 0, 'kalteng_sync_status' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $row = (new EpajakReportModule())->baseQuery()->first();

        $this->assertSame('TERTUNDA', $row->status);
    }
}
