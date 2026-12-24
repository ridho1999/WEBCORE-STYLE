<?php

namespace CoreBank\Master\Modules\Base;

use CoreBank\Master\Modules\Base\Models\WasteTransaction;
use CoreBank\Master\Modules\Contracts\ModuleContract;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Padanan dari SummarySampahSummary di project lama — rekap persentase
 * sukses/gagal transaksi retribusi sampah per terminal/petugas.
 *
 * Laporan agregat (GROUP BY per brand/terminal/cabang/merchant/petugas)
 * -- id sintetis ROW_NUMBER() OVER (...) + fromSub().
 */
class SampahSummaryModule implements ModuleContract
{
    public function key(): string
    {
        return 'summary_sampah';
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
            ['key' => 'username', 'label' => 'Petugas', 'order' => 8, 'format' => null, 'source' => null],
            ['key' => 'transaksi_berhasil', 'label' => 'Transaksi Berhasil', 'order' => 9, 'format' => 'percent', 'source' => null],
            ['key' => 'transaksi_gagal', 'label' => 'Transaksi Gagal', 'order' => 10, 'format' => 'percent', 'source' => null],
        ];
    }

    public function baseQuery(): Builder
    {
        $idBrandMobile = DB::table('config_map')->where('config_map_id', 'id_brand_mobile')->value('config_map_val') ?? '';

        $sub = WasteTransaction::query()
            ->from('waste_transaction as wt')
            ->leftJoin('merchants as merchant', 'wt.mid', '=', 'merchant.mid')
            ->leftJoin('reff_cabang as rc', 'rc.id', '=', 'merchant.cabang_id')
            ->leftJoin('users as u', 'u.username', '=', 'wt.user_uid')
            ->leftJoin('devices as d', 'd.id', '=', 'wt.device_id')
            ->selectRaw("
                ROW_NUMBER() OVER (ORDER BY rc.kode_cabang, wt.mid, wt.tid) as id,
                COALESCE(rc.kode_cabang, '-') as kode_cabang,
                COALESCE(rc.name_cabang, '-') as name_cabang,
                COALESCE(wt.mid, '-') as mid,
                COALESCE(merchant.name, '-') as merchant_nm,
                COALESCE(NULLIF(wt.tid, ''), '-') as tid,
                COALESCE(NULLIF(d.tid_qris, ''), '-') as tid_qris,
                (CASE WHEN CAST(d.device_brand_id AS TEXT) = '{$idBrandMobile}' THEN 'Mobile' ELSE 'EDC' END) as name_brand,
                COALESCE(u.username, '-') as username,
                (100.0 * COUNT(CASE WHEN wt.transaction_status_id = 0 THEN 1 ELSE NULL END) / COUNT(wt.transaction_id)) as transaksi_berhasil,
                (100.0 * COUNT(CASE WHEN wt.transaction_status_id != 0 THEN 1 ELSE NULL END) / COUNT(wt.transaction_id)) as transaksi_gagal
            ")
            ->groupBy('d.device_brand_id', 'rc.kode_cabang', 'rc.name_cabang', 'wt.mid', 'merchant.name', 'wt.tid', 'u.username', 'd.tid_qris');

        return WasteTransaction::query()->fromSub($sub, 'sampah_summary');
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
