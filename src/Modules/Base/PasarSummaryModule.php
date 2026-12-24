<?php

namespace CoreBank\Master\Modules\Base;

use CoreBank\Master\Modules\Base\Models\PasarTransaction;
use CoreBank\Master\Modules\Contracts\ModuleContract;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Padanan dari SummaryPasarSummary di project lama — rekap jumlah & nominal
 * transaksi pasar per cabang/merchant/toko, dipecah sukses vs gagal.
 *
 * Catatan investigasi: di project lama, method ini sendiri masih berisi
 * komentar "TODO: tambahkan label kolom"/"TODO: sesuaikan dengan kolom di
 * database", dan query-nya menghitung beberapa breakdown tambahan
 * (transaksi_on_us/off_us/qris/kredit/tunai per payment_type_id) yang
 * TIDAK PERNAH disurfacekan lewat columns()/titleColumns() -- artinya
 * laporan ini belum selesai dikerjakan di project lama sendiri. Hanya
 * kolom yang benar-benar dideklarasikan di columns() yang diporting di
 * sini; breakdown per payment_type_id yang mati tidak dibawa.
 *
 * Laporan agregat (GROUP BY per cabang/merchant/toko) -- id sintetis
 * ROW_NUMBER() OVER (...) + fromSub().
 */
class PasarSummaryModule implements ModuleContract
{
    public function key(): string
    {
        return 'summary_pasar';
    }

    public function columns(): array
    {
        return [
            ['key' => 'kode_cabang', 'label' => 'Kode Cabang', 'order' => 1, 'format' => null, 'source' => null],
            ['key' => 'name_cabang', 'label' => 'Nama Cabang', 'order' => 2, 'format' => null, 'source' => null],
            ['key' => 'mid', 'label' => 'Merchant Id', 'order' => 3, 'format' => null, 'source' => null],
            ['key' => 'merchant_nm', 'label' => 'Nama Merchant', 'order' => 4, 'format' => null, 'source' => null],
            ['key' => 'toko_nm', 'label' => 'Nama Toko', 'order' => 5, 'format' => null, 'source' => null],
            ['key' => 'tid', 'label' => 'Terminal ID', 'order' => 6, 'format' => null, 'source' => null],
            ['key' => 'tid_qris', 'label' => 'TID QRIS', 'order' => 7, 'format' => null, 'source' => null],
            ['key' => 'name_brand', 'label' => 'Brand', 'order' => 8, 'format' => null, 'source' => null],
            ['key' => 'qty_berhasil', 'label' => 'Jumlah Berhasil', 'order' => 9, 'format' => null, 'source' => null],
            ['key' => 'jumlah_berhasil', 'label' => 'Nominal Berhasil', 'order' => 10, 'format' => 'currency', 'source' => null],
            ['key' => 'qty_gagal', 'label' => 'Jumlah Gagal', 'order' => 11, 'format' => null, 'source' => null],
            ['key' => 'jumlah_gagal', 'label' => 'Nominal Gagal', 'order' => 12, 'format' => 'currency', 'source' => null],
            ['key' => 'transaksi_berhasil', 'label' => 'Transaksi Berhasil', 'order' => 13, 'format' => 'percent', 'source' => null],
            ['key' => 'transaksi_gagal', 'label' => 'Transaksi Gagal', 'order' => 14, 'format' => 'percent', 'source' => null],
        ];
    }

    public function baseQuery(): Builder
    {
        $idBrandMobile = DB::table('config_map')->where('config_map_id', 'id_brand_mobile')->value('config_map_val') ?? '';

        $sub = DB::table('pasar_transaction as pt')
            ->leftJoin('toko as t', 't.id', '=', 'pt.toko_id')
            ->leftJoin('merchants as merchant', 'merchant.mid', '=', 'pt.mid')
            ->leftJoin('reff_cabang as rc', 'rc.id', '=', 'merchant.cabang_id')
            ->leftJoin('devices as d', 'd.id', '=', 'pt.device_id')
            ->selectRaw("
                ROW_NUMBER() OVER (ORDER BY rc.kode_cabang, merchant.mid, t.toko_nm) as id,
                COALESCE(rc.kode_cabang, '-') as kode_cabang,
                COALESCE(rc.name_cabang, '-') as name_cabang,
                COALESCE(pt.mid, '-') as mid,
                COALESCE(merchant.name, '-') as merchant_nm,
                COALESCE(t.toko_nm, '-') as toko_nm,
                COALESCE(NULLIF(pt.tid, ''), '-') as tid,
                COALESCE(NULLIF(d.tid_qris, ''), '-') as tid_qris,
                (CASE WHEN CAST(d.device_brand_id AS TEXT) = '{$idBrandMobile}' THEN 'Mobile' ELSE 'EDC' END) as name_brand,
                SUM(CASE WHEN pt.transaction_status_id = 0 THEN 1 ELSE 0 END) as qty_berhasil,
                SUM(CASE WHEN pt.transaction_status_id = 0 THEN pt.amount ELSE 0 END) as jumlah_berhasil,
                SUM(CASE WHEN pt.transaction_status_id != 0 THEN 1 ELSE 0 END) as qty_gagal,
                SUM(CASE WHEN pt.transaction_status_id != 0 THEN pt.amount ELSE 0 END) as jumlah_gagal,
                (100.0 * SUM(CASE WHEN pt.transaction_status_id = 0 THEN 1 ELSE 0 END) / COUNT(*)) as transaksi_berhasil,
                (100.0 * SUM(CASE WHEN pt.transaction_status_id != 0 THEN 1 ELSE 0 END) / COUNT(*)) as transaksi_gagal
            ")
            ->groupBy('rc.kode_cabang', 'rc.name_cabang', 'pt.mid', 'merchant.name', 't.toko_nm', 'pt.tid', 'd.tid_qris', 'd.device_brand_id');

        return PasarTransaction::query()->fromSub($sub, 'pasar_summary');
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
