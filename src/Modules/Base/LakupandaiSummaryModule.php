<?php

namespace CoreBank\Master\Modules\Base;

use CoreBank\Master\Modules\Base\Models\Transaction;
use CoreBank\Master\Modules\Contracts\ModuleContract;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Padanan dari SummaryLakupandaiSummary di project lama — rekap transaksi
 * per merchant/terminal untuk daftar layanan "lakupandai" tertentu (daftar
 * service_id di bawah persis seperti di project lama; tidak diketahui makna
 * bisnis tiap kode selain bahwa itu daftar whitelist, jadi dipertahankan apa
 * adanya, bukan ditebak ulang).
 *
 * name_brand (Mobile vs EDC) di project lama dihitung dengan membandingkan
 * device.brand ke nilai config_map('id_brand_mobile') — di sini id brand
 * dibandingkan ke config_map lewat subquery skalar supaya tidak hardcode ID.
 *
 * Sama seperti RekapTrxReportModule: laporan agregat tanpa id alami, jadi
 * dibungkus fromSub() + id sintetis ROW_NUMBER() OVER (...) supaya
 * CursorPaginator (yang selalu mengurutkan/memfilter lewat kolom `id`) tetap
 * valid. Badge HTML, format rupiah, dan sufiks "%" di project lama sengaja
 * tidak diporting — read-only murni dengan data mentah, format tampilan
 * jadi tanggung jawab lapisan rendering generik (lihat kolom 'format').
 */
class LakupandaiSummaryModule implements ModuleContract
{
    private const LAKUPANDAI_SERVICE_IDS = [
        '600006', '600001', '600003', '600010', '600005', '400005', '600012',
        '600009', '600008', '600007', '600011', '600013', '600016', '600002',
        '400002', '400001', '300003', '300005', '300001', '300007', '900002', '900004',
    ];

    public function key(): string
    {
        return 'summary_lakupandai';
    }

    public function columns(): array
    {
        return [
            ['key' => 'kode_cabang', 'label' => 'Kode Cabang', 'order' => 1, 'format' => null, 'source' => null],
            ['key' => 'name_cabang', 'label' => 'Nama Cabang', 'order' => 2, 'format' => null, 'source' => null],
            ['key' => 'mid', 'label' => 'Merchant ID', 'order' => 3, 'format' => null, 'source' => null],
            ['key' => 'merchant_nm', 'label' => 'Nama Merchant', 'order' => 4, 'format' => null, 'source' => null],
            ['key' => 'tid', 'label' => 'Terminal ID', 'order' => 5, 'format' => null, 'source' => null],
            ['key' => 'tid_qris', 'label' => 'TID QRIS', 'order' => 6, 'format' => null, 'source' => null],
            ['key' => 'name_brand', 'label' => 'Brand', 'order' => 7, 'format' => null, 'source' => null],
            ['key' => 'jml_total', 'label' => 'Jumlah Transaksi', 'order' => 8, 'format' => null, 'source' => null],
            ['key' => 'nominal_total', 'label' => 'Total Nominal', 'order' => 9, 'format' => 'currency', 'source' => null],
            ['key' => 'transaksi_berhasil_persen', 'label' => 'Transaksi Berhasil (%)', 'order' => 10, 'format' => null, 'source' => null],
            ['key' => 'transaksi_gagal_persen', 'label' => 'Transaksi Gagal (%)', 'order' => 11, 'format' => null, 'source' => null],
        ];
    }

    public function baseQuery(): Builder
    {
        $serviceIds = self::LAKUPANDAI_SERVICE_IDS;

        $sub = DB::table('transaction as t')
            ->leftJoin('merchants as m', 'm.mid', '=', 't.mid')
            ->leftJoin('reff_cabang as rc', 'rc.id', '=', 'm.cabang_id')
            ->leftJoin('devices as d', 'd.id', '=', 't.device_id')
            ->whereIn('t.service_id', $serviceIds)
            ->selectRaw("
                ROW_NUMBER() OVER (ORDER BY rc.kode_cabang, m.name, t.mid, t.tid) as id,
                COALESCE(rc.kode_cabang, '-') as kode_cabang,
                COALESCE(rc.name_cabang, '-') as name_cabang,
                COALESCE(t.mid, '-') as mid,
                COALESCE(m.name, '-') as merchant_nm,
                COALESCE(t.tid, '-') as tid,
                COALESCE(NULLIF(d.tid_qris, ''), '-') as tid_qris,
                CASE
                    WHEN CAST(d.device_brand_id AS TEXT) = (SELECT config_map_val FROM config_map WHERE config_map_id = 'id_brand_mobile')
                    THEN 'Mobile'
                    ELSE 'EDC'
                END as name_brand,
                COUNT(*) as jml_total,
                SUM(t.amount) as nominal_total,
                ROUND(COUNT(CASE WHEN t.transaction_status_id = 0 THEN 1 END) * 100.0 / COUNT(*), 2) as transaksi_berhasil_persen,
                ROUND(COUNT(CASE WHEN t.transaction_status_id != 0 THEN 1 END) * 100.0 / COUNT(*), 2) as transaksi_gagal_persen
            ")
            ->groupBy('rc.kode_cabang', 'rc.name_cabang', 'm.name', 't.mid', 't.tid', 'd.device_brand_id', 'd.tid_qris');

        return Transaction::query()->fromSub($sub, 'lakupandai_summary');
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
