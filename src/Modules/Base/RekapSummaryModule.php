<?php

namespace CoreBank\Master\Modules\Base;

use CoreBank\Master\Modules\Base\Models\Transaction;
use CoreBank\Master\Modules\Base\Models\TransaksiParameter;
use CoreBank\Master\Modules\Contracts\ModuleContract;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Padanan dari SummaryRekapSummary di project lama — "Rekapitulasi BEP":
 * untuk setiap cabang, hitung berapa banyak TID yang rata-rata omzet
 * bulanannya (tahun berjalan) jatuh ke kategori optimis/rata-rata/
 * pesimis/gagal, berdasarkan ambang batas di reff_transaksi_parameter.
 *
 * Dua lapis agregasi (persis struktur CTE `tblCabangRanking` di source
 * lama, bukan nama tabel sungguhan -- base class mendeklarasikan
 * `$table = 'tblCabangRanking'` tapi baseQuery()-nya sendiri tidak pernah
 * dipakai karena query() di MASTER full override dengan raw SQL):
 * 1. Per TID: rata-rata omzet bulanan tahun berjalan (SUM(amount) status
 *    sukses / bulan berjalan), dikelompokkan per cabang+kota+merchant+tid.
 * 2. Per cabang: hitung berapa TID yang omzet rata-ratanya masuk ke
 *    masing-masing kategori ambang batas.
 * Lapis luar (wrapping fromSub) menambah id sintetis ROW_NUMBER() dan
 * menghitung total/recommend dari kolom count_* yang sudah dimaterialisasi
 * (tidak bisa mereferensikan alias SUM(...) di SELECT list yang sama).
 *
 * PERINGATAN -- bug/kuirk legacy yang DIPERTAHANKAN apa adanya: binding
 * placeholder SQL di source lama DISILANGKAN terhadap nama parameternya
 * sendiri -- `:optimis` diisi dari reff_transaksi_parameter.fee_parameter
 * WHERE name_parameter='pesimis', `:pesimis` diisi dari WHERE
 * name_parameter='ratarata', dan `:ratarata` diisi dari WHERE
 * name_parameter='optimis'. Ini kemungkinan salah label di source lama,
 * tapi karena tidak ada spesifikasi dan nilai reff_transaksi_parameter di
 * produksi kemungkinan sudah dikonfigurasi mengompensasi persilangan ini
 * (supaya tangga ambang batasnya tetap naik), persilangan ini DIPORTING
 * SAMA PERSIS, bukan diperbaiki -- konsisten dengan kebijakan "reproduksi
 * perilaku berjalan apa adanya" di tier ini.
 *
 * `count_merchant_tutup` (dihitung di SQL lama dari `merchant.is_active`)
 * tidak pernah muncul di columns()/titleColumns() -- field mati, tidak
 * diporting (konsisten dengan "port hanya kontrak yang hidup").
 *
 * Blok filter di query() asli SELURUHNYA dikomentari (tidak pernah aktif
 * di produksi) -- filters() di sini sengaja kosong, bukan filter yang
 * dihilangkan karena mismatch mekanisme seperti grup lain, tapi karena
 * di source lama sendiri memang tidak pernah benar-benar jalan.
 */
class RekapSummaryModule implements ModuleContract
{
    public function key(): string
    {
        return 'summary_rekap';
    }

    public function columns(): array
    {
        return [
            ['key' => 'kode_cabang', 'label' => 'Kode Cabang', 'order' => 1, 'format' => null, 'source' => null],
            ['key' => 'kode_dati', 'label' => 'Kode Dati', 'order' => 2, 'format' => null, 'source' => null],
            ['key' => 'name_cabang', 'label' => 'Cabang', 'order' => 3, 'format' => null, 'source' => null],
            ['key' => 'count_optimis', 'label' => 'Optimis', 'order' => 4, 'format' => null, 'source' => null],
            ['key' => 'count_ratarata', 'label' => 'Rata-rata', 'order' => 5, 'format' => null, 'source' => null],
            ['key' => 'count_pesimis', 'label' => 'Pesimis', 'order' => 6, 'format' => null, 'source' => null],
            ['key' => 'count_gagal', 'label' => 'Gagal', 'order' => 7, 'format' => null, 'source' => null],
            ['key' => 'total', 'label' => 'Total', 'order' => 8, 'format' => null, 'source' => null],
            ['key' => 'recommend', 'label' => 'Rekomendasi', 'order' => 9, 'format' => null, 'source' => null],
        ];
    }

    public function baseQuery(): Builder
    {
        $startYear = Carbon::now()->startOfYear()->toDateString();
        $endYear = Carbon::now()->toDateString();
        $countMonth = Carbon::now()->month;

        // Lihat PERINGATAN di doc-comment kelas: persilangan nama ini
        // disengaja, meniru persis source lama.
        $boundToOptimisPlaceholder = TransaksiParameter::where('name_parameter', 'pesimis')->value('fee_parameter') ?? 0;
        $boundToPesimisPlaceholder = TransaksiParameter::where('name_parameter', 'ratarata')->value('fee_parameter') ?? 0;
        $boundToRatarataPlaceholder = TransaksiParameter::where('name_parameter', 'optimis')->value('fee_parameter') ?? 0;

        $perTid = DB::table('merchants as m')
            ->leftJoin('transaction as t', 't.mid', '=', 'm.mid')
            ->leftJoin('reff_cabang as rc', 'rc.id', '=', 'm.cabang_id')
            ->leftJoin('reff_kota as rk', 'rk.id', '=', 'rc.kota_id')
            ->selectRaw('
                rc.kode_cabang, rc.name_cabang, rk.kode_dati, t.tid,
                SUM(CASE
                        WHEN t.transaction_status_id = 0 AND t.transaction_time >= ? AND t.transaction_time <= ?
                        THEN t.amount ELSE 0
                END) / NULLIF(?, 0) as total_amount
            ', [$startYear, $endYear, $countMonth])
            ->groupBy('rc.id', 'rc.kode_cabang', 'rc.name_cabang', 'rk.kode_dati', 'm.mid', 't.tid');

        $byCabang = DB::query()
            ->fromSub($perTid, 'tcr')
            ->selectRaw('
                tcr.kode_cabang, tcr.name_cabang, tcr.kode_dati,
                SUM(CASE WHEN tcr.total_amount > ? THEN 1 ELSE 0 END) as count_optimis,
                SUM(CASE WHEN tcr.total_amount >= ? AND tcr.total_amount < ? THEN 1 ELSE 0 END) as count_ratarata,
                SUM(CASE WHEN tcr.total_amount >= ? AND tcr.total_amount < ? THEN 1 ELSE 0 END) as count_pesimis,
                SUM(CASE WHEN tcr.total_amount < ? THEN 1 ELSE 0 END) as count_gagal
            ', [
                $boundToOptimisPlaceholder,
                $boundToRatarataPlaceholder, $boundToOptimisPlaceholder,
                $boundToPesimisPlaceholder, $boundToRatarataPlaceholder,
                $boundToPesimisPlaceholder,
            ])
            ->groupBy('tcr.kode_cabang', 'tcr.name_cabang', 'tcr.kode_dati');

        $withTotals = DB::query()
            ->fromSub($byCabang, 'bc')
            ->selectRaw('
                ROW_NUMBER() OVER (ORDER BY bc.kode_cabang) as id,
                bc.kode_cabang, bc.kode_dati, bc.name_cabang,
                bc.count_optimis, bc.count_ratarata, bc.count_pesimis, bc.count_gagal,
                (bc.count_optimis + bc.count_ratarata + bc.count_pesimis + bc.count_gagal) as total,
                bc.count_gagal as recommend
            ');

        return Transaction::query()->fromSub($withTotals, 'summary_rekap');
    }

    public function slots(): array
    {
        return ['header_actions' => [], 'extra_columns' => [], 'extra_filters' => []];
    }

    public function formFields(): array
    {
        return [];
    }

    public function filters(): array
    {
        return [];
    }

    public function actions(): array
    {
        return ['create' => false, 'update' => false, 'delete' => false, 'export' => false, 'import' => false];
    }

    public function customActions(): array
    {
        return [];
    }
}
