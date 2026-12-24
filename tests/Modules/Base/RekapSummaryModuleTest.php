<?php

namespace CoreBank\Master\Tests\Modules\Base;

use CoreBank\Master\Modules\Base\RekapSummaryModule;
use CoreBank\Master\Tests\TestCase;
use Illuminate\Support\Facades\DB;

class RekapSummaryModuleTest extends TestCase
{
    public function test_key_and_actions(): void
    {
        $module = new RekapSummaryModule();

        $this->assertSame('summary_rekap', $module->key());
        $this->assertSame([
            'create' => false,
            'update' => false,
            'delete' => false,
            'export' => false,
            'import' => false,
        ], $module->actions());
    }

    public function test_buckets_tid_average_monthly_omzet_by_threshold(): void
    {
        $kotaId = DB::table('reff_kota')->insertGetId([
            'name_kota' => 'Kota Rekap', 'kode_dati' => 'DATI-1',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $cabangId = DB::table('reff_cabang')->insertGetId([
            'name_cabang' => 'Cabang Rekap', 'kode_cabang' => 'CAB-REKAP', 'kota_id' => $kotaId,
            'jenis_cabang' => 'utama', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $midOptimis = DB::table('merchants')->insertGetId([
            'mid' => 'MID-OPTIMIS', 'name' => 'Toko Optimis', 'cabang_id' => $cabangId,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $midRatarata = DB::table('merchants')->insertGetId([
            'mid' => 'MID-RATARATA', 'name' => 'Toko Ratarata', 'cabang_id' => $cabangId,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $midPesimis = DB::table('merchants')->insertGetId([
            'mid' => 'MID-PESIMIS', 'name' => 'Toko Pesimis', 'cabang_id' => $cabangId,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $midGagal = DB::table('merchants')->insertGetId([
            'mid' => 'MID-GAGAL', 'name' => 'Toko Gagal', 'cabang_id' => $cabangId,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        // reff_transaksi_parameter -- nilai sengaja dipilih supaya tangga
        // ambang batas TETAP NAIK setelah persilangan binding legacy
        // (lihat PERINGATAN di RekapSummaryModule): optimis=200, ratarata=100,
        // pesimis=300 -> setelah disilangkan jadi :optimis=300, :pesimis=100,
        // :ratarata=200 (urutan naik: 100 < 200 < 300), persis seperti admin
        // produksi kemungkinan sudah mengompensasi kuirk ini.
        DB::table('reff_transaksi_parameter')->insert([
            ['name_parameter' => 'optimis', 'fee_parameter' => 200, 'created_at' => now(), 'updated_at' => now()],
            ['name_parameter' => 'ratarata', 'fee_parameter' => 100, 'created_at' => now(), 'updated_at' => now()],
            ['name_parameter' => 'pesimis', 'fee_parameter' => 300, 'created_at' => now(), 'updated_at' => now()],
        ]);

        $month = now()->month;

        // Omzet tahun berjalan / bulan berjalan harus persis: 350 (optimis,
        // >300), 250 (ratarata, 200<=x<300), 150 (pesimis, 100<=x<200),
        // 50 (gagal, <100). transaction_time dipakai kemarin (bukan "now()")
        // karena endYear di query() adalah tanggal hari ini TANPA jam
        // (Carbon::now()->format('Y-m-d')) -- dibandingkan ke kolom
        // datetime lewat "<=", perbandingan string/timestamp ini secara
        // efektif berarti "< hari ini jam 00:00", jadi transaksi HARI INI
        // justru tidak pernah ikut terhitung. Ini perilaku legacy apa
        // adanya (lihat PERINGATAN di RekapSummaryModule), bukan sesuatu
        // yang diperbaiki di sini -- makanya data uji dipasang kemarin
        // supaya benar-benar diuji di dalam rentang yang legacy maksudkan.
        DB::table('transaction')->insert([
            ['transaction_id' => 'TX-OPTIMIS', 'mid' => 'MID-OPTIMIS', 'tid' => 'TID-OPTIMIS',
                'transaction_status_id' => 0, 'amount' => 350 * $month, 'transaction_time' => now()->subDay(),
                'created_at' => now(), 'updated_at' => now()],
            ['transaction_id' => 'TX-RATARATA', 'mid' => 'MID-RATARATA', 'tid' => 'TID-RATARATA',
                'transaction_status_id' => 0, 'amount' => 250 * $month, 'transaction_time' => now()->subDay(),
                'created_at' => now(), 'updated_at' => now()],
            ['transaction_id' => 'TX-PESIMIS', 'mid' => 'MID-PESIMIS', 'tid' => 'TID-PESIMIS',
                'transaction_status_id' => 0, 'amount' => 150 * $month, 'transaction_time' => now()->subDay(),
                'created_at' => now(), 'updated_at' => now()],
            ['transaction_id' => 'TX-GAGAL', 'mid' => 'MID-GAGAL', 'tid' => 'TID-GAGAL',
                'transaction_status_id' => 0, 'amount' => 50 * $month, 'transaction_time' => now()->subDay(),
                'created_at' => now(), 'updated_at' => now()],
        ]);

        $rows = (new RekapSummaryModule())->baseQuery()->get();

        $this->assertCount(1, $rows);
        $row = $rows->first();

        $this->assertSame('CAB-REKAP', $row->kode_cabang);
        $this->assertSame('DATI-1', $row->kode_dati);
        $this->assertSame('Cabang Rekap', $row->name_cabang);
        $this->assertSame(1, (int) $row->count_optimis);
        $this->assertSame(1, (int) $row->count_ratarata);
        $this->assertSame(1, (int) $row->count_pesimis);
        $this->assertSame(1, (int) $row->count_gagal);
        $this->assertSame(4, (int) $row->total);
        $this->assertSame(1, (int) $row->recommend);
    }
}
