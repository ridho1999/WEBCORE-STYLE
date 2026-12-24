<?php

namespace CoreBank\Master\Modules\Base;

use CoreBank\Master\Modules\Base\Models\ParkTransaction;
use CoreBank\Master\Modules\Contracts\ModuleContract;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Padanan dari SummaryParkirSummary di project lama — rekap persentase
 * sukses/gagal transaksi parkir per terminal/cabang/merchant.
 *
 * Catatan investigasi: sama seperti SummaryPasarSummary, Source MASTER
 * laporan ini sendiri masih berisi komentar "TODO: tambahkan label
 * kolom"/"TODO: sesuaikan dengan kolom di database", dan query-nya
 * menghitung banyak breakdown tambahan (transaksi_on_us/off_us/qris/
 * kredit/tunai per payment_type_id, count, nominal, total_transaksi, dst)
 * yang TIDAK PERNAH disurfacekan lewat columns()/titleColumns() --
 * laporan ini belum selesai dikerjakan di project lama sendiri. Hanya
 * kolom yang benar-benar dideklarasikan di columns() yang diporting di
 * sini.
 *
 * Laporan agregat (GROUP BY per brand/terminal/cabang/merchant) -- id
 * sintetis ROW_NUMBER() OVER (...) + fromSub().
 */
class ParkirSummaryModule implements ModuleContract
{
    public function key(): string
    {
        return 'summary_parkir';
    }

    public function columns(): array
    {
        return [
            ['key' => 'kode_cabang', 'label' => 'Kode Cabang', 'order' => 1, 'format' => null, 'source' => null],
            ['key' => 'name_cabang', 'label' => 'Nama Cabang', 'order' => 2, 'format' => null, 'source' => null],
            ['key' => 'mid', 'label' => 'Merchant Id', 'order' => 3, 'format' => null, 'source' => null],
            ['key' => 'merchant_nm', 'label' => 'Nama Merchant', 'order' => 4, 'format' => null, 'source' => null],
            ['key' => 'tid', 'label' => 'Terminal ID', 'order' => 5, 'format' => null, 'source' => null],
            ['key' => 'tid_qris', 'label' => 'TID QRIS', 'order' => 6, 'format' => null, 'source' => null],
            ['key' => 'name_brand', 'label' => 'Brand', 'order' => 7, 'format' => null, 'source' => null],
            ['key' => 'transaksi_berhasil', 'label' => 'Transaksi Berhasil', 'order' => 8, 'format' => 'percent', 'source' => null],
            ['key' => 'transaksi_gagal', 'label' => 'Transaksi Gagal', 'order' => 9, 'format' => 'percent', 'source' => null],
        ];
    }

    public function baseQuery(): Builder
    {
        $idBrandMobile = DB::table('config_map')->where('config_map_id', 'id_brand_mobile')->value('config_map_val') ?? '';

        // Catatan: persentase berhasil/gagal di project lama dihitung dengan
        // rumus aneh "* 0.1 * 1000 / count" (setara * 100 / count), bukan
        // "* 100.0 / count" yang lebih lazim -- secara matematis identik,
        // jadi diporting sebagai (100.0 * ... / COUNT(*)) yang setara tapi
        // lebih jelas, konsisten dengan PasarSummaryModule.
        $sub = DB::table('park_transaction as pt')
            ->leftJoin('merchants as merchant', 'merchant.mid', '=', 'pt.mid')
            ->leftJoin('reff_cabang as rc', 'rc.id', '=', 'merchant.cabang_id')
            ->leftJoin('devices as d', 'd.id', '=', 'pt.device_id')
            ->selectRaw("
                ROW_NUMBER() OVER (ORDER BY rc.kode_cabang, merchant.mid, pt.tid) as id,
                COALESCE(rc.kode_cabang, '-') as kode_cabang,
                COALESCE(rc.name_cabang, '-') as name_cabang,
                COALESCE(pt.mid, '-') as mid,
                COALESCE(merchant.name, '-') as merchant_nm,
                COALESCE(NULLIF(pt.tid, ''), '-') as tid,
                COALESCE(NULLIF(d.tid_qris, ''), '-') as tid_qris,
                (CASE WHEN CAST(d.device_brand_id AS TEXT) = '{$idBrandMobile}' THEN 'Mobile' ELSE 'EDC' END) as name_brand,
                (100.0 * COUNT(CASE WHEN pt.transaction_status_id = 0 THEN 1 ELSE NULL END) / COUNT(pt.transaction_id)) as transaksi_berhasil,
                (100.0 * COUNT(CASE WHEN pt.transaction_status_id != 0 THEN 1 ELSE NULL END) / COUNT(pt.transaction_id)) as transaksi_gagal
            ")
            ->groupBy('d.device_brand_id', 'pt.tid', 'rc.kode_cabang', 'rc.name_cabang', 'pt.mid', 'merchant.name', 'd.tid_qris');

        return ParkTransaction::query()->fromSub($sub, 'parkir_summary');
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
