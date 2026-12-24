<?php

namespace CoreBank\Master\Tests\Modules\Base;

use CoreBank\Master\Modules\Base\EpajakSummaryModule;
use CoreBank\Master\Tests\TestCase;
use Illuminate\Support\Facades\DB;

class EpajakSummaryModuleTest extends TestCase
{
    public function test_declares_key_and_no_write_actions(): void
    {
        $module = new EpajakSummaryModule();

        $this->assertSame('summary_epajak', $module->key());
        $this->assertSame(
            ['create' => false, 'update' => false, 'delete' => false, 'export' => false, 'import' => false],
            $module->actions(),
        );
    }

    public function test_sums_per_kabupaten_and_excludes_unsynced_and_orphan_mid(): void
    {
        DB::table('merchants')->insert([
            'mid' => 'MID-1', 'name' => 'Toko Pajak A', 'status' => 'active',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        DB::table('epajak_transaction')->insert([
            ['transaction_id' => 'EPJK-1', 'mid' => 'MID-1',
                'resp_pokok_pajak' => 100000, 'resp_pokok_opsen' => 5000, 'resp_jumlah_bayar' => 105000,
                'req_kode_daerah' => 'KAB-01', 'req_kode_daerah_nm' => 'Kabupaten Satu',
                'transaction_time' => now(), 'transaction_status_id' => 0, 'kalteng_sync_status' => 0,
                'created_at' => now(), 'updated_at' => now()],
            // Belum sinkron -- harus dikecualikan dari rekap.
            ['transaction_id' => 'EPJK-2', 'mid' => 'MID-1',
                'resp_pokok_pajak' => 999999, 'resp_pokok_opsen' => 999999, 'resp_jumlah_bayar' => 999999,
                'req_kode_daerah' => 'KAB-01', 'req_kode_daerah_nm' => 'Kabupaten Satu',
                'transaction_time' => now(), 'transaction_status_id' => 0, 'kalteng_sync_status' => 1,
                'created_at' => now(), 'updated_at' => now()],
            // mid tidak terdaftar di merchants -- harus dikecualikan (inner join).
            ['transaction_id' => 'EPJK-3', 'mid' => 'MID-ORPHAN',
                'resp_pokok_pajak' => 888888, 'resp_pokok_opsen' => 888888, 'resp_jumlah_bayar' => 888888,
                'req_kode_daerah' => 'KAB-01', 'req_kode_daerah_nm' => 'Kabupaten Satu',
                'transaction_time' => now(), 'transaction_status_id' => 0, 'kalteng_sync_status' => 0,
                'created_at' => now(), 'updated_at' => now()],
        ]);

        $row = (new EpajakSummaryModule())->baseQuery()->first();

        $this->assertSame('KAB-01', $row->req_kode_daerah);
        $this->assertSame(100000.0, (float) $row->resp_pokok_pajak);
        $this->assertSame(105000.0, (float) $row->resp_jumlah_bayar);
    }
}
