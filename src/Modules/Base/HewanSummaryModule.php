<?php

namespace CoreBank\Master\Modules\Base;

use CoreBank\Master\Modules\Base\Models\GeneralRetribusiTransaction;
use CoreBank\Master\Modules\Contracts\ModuleContract;
use Illuminate\Database\Eloquent\Builder;

/**
 * Padanan dari SummaryHewanSummary di project lama — rekap jumlah &
 * nominal sukses/gagal retribusi hewan (type_retribusi = 'noncommon')
 * per cabang/merchant/terminal/kategori/jenis. Sama persis dengan
 * GeneralSummaryModule kecuali filternya dan tambahan join ke
 * general_retribusi_transaction_checkout (gtc) -- lihat catatan TODO-stub
 * dan name_brand-via-reff_brand di GeneralSummaryModule, berlaku sama
 * di sini.
 *
 * Laporan agregat (GROUP BY per cabang/merchant/terminal/kategori) -- id
 * sintetis ROW_NUMBER() OVER (...) + fromSub().
 */
class HewanSummaryModule implements ModuleContract
{
    public function key(): string
    {
        return 'summary_hewan';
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
            ['key' => 'keterangan_general', 'label' => 'Kategori Retribusi', 'order' => 8, 'format' => null, 'source' => null],
            ['key' => 'keterangan_general_type', 'label' => 'Tipe Retribusi', 'order' => 9, 'format' => null, 'source' => null],
            ['key' => 'qty_berhasil', 'label' => 'Jumlah Berhasil', 'order' => 10, 'format' => null, 'source' => null],
            ['key' => 'nominal_berhasil', 'label' => 'Nominal Berhasil', 'order' => 11, 'format' => 'currency', 'source' => null],
            ['key' => 'qty_gagal', 'label' => 'Jumlah Gagal', 'order' => 12, 'format' => null, 'source' => null],
            ['key' => 'nominal_gagal', 'label' => 'Nominal Gagal', 'order' => 13, 'format' => 'currency', 'source' => null],
            ['key' => 'transaksi_berhasil', 'label' => 'Transaksi Berhasil', 'order' => 14, 'format' => 'percent', 'source' => null],
            ['key' => 'transaksi_gagal', 'label' => 'Transaksi Gagal', 'order' => 15, 'format' => 'percent', 'source' => null],
        ];
    }

    public function baseQuery(): Builder
    {
        $sub = GeneralRetribusiTransaction::query()
            ->from('general_retribusi_transaction as tt')
            ->leftJoin('merchants as merchant', 'merchant.mid', '=', 'tt.mid')
            ->leftJoin('reff_cabang as rc', 'rc.id', '=', 'merchant.cabang_id')
            ->leftJoin('general_retribusi_transaction_checkout as gtc', 'tt.transaction_id', '=', 'gtc.transaction_id')
            ->leftJoin('general_retribusi_transaction_detail as ttd', 'tt.transaction_id', '=', 'ttd.transaction_id')
            ->leftJoin('merchant_general_retribusi_type as mtt', 'mtt.id', '=', 'ttd.merchant_general_retribusi_type_id')
            ->leftJoin('reff_general as rt', 'rt.general_id', '=', 'mtt.general_id')
            ->leftJoin('reff_general_type as rtt', 'rtt.general_type_id', '=', 'mtt.general_type_id')
            ->leftJoin('devices as d', 'd.id', '=', 'tt.device_id')
            ->leftJoin('reff_brand as rb2', 'rb2.id_brand', '=', 'd.device_brand_id')
            ->whereNotNull('rt.keterangan')
            ->where('rt.type_retribusi', '=', 'noncommon')
            ->selectRaw("
                ROW_NUMBER() OVER (ORDER BY rc.kode_cabang, merchant.mid, tt.tid) as id,
                COALESCE(rc.kode_cabang, '-') as kode_cabang,
                COALESCE(rc.name_cabang, '-') as name_cabang,
                COALESCE(tt.mid, '-') as mid,
                COALESCE(merchant.name, '-') as merchant_nm,
                COALESCE(NULLIF(tt.tid, ''), '-') as tid,
                COALESCE(NULLIF(d.tid_qris, ''), '-') as tid_qris,
                COALESCE(rb2.name_brand, '-') as name_brand,
                COALESCE(rt.keterangan, '-') as keterangan_general,
                COALESCE(rtt.keterangan, '-') as keterangan_general_type,
                SUM(CASE WHEN tt.transaction_status_id = 0 THEN 1 ELSE 0 END) as qty_berhasil,
                SUM(CASE WHEN tt.transaction_status_id = 0 THEN COALESCE(ttd.qty, 0) * COALESCE(ttd.harga, 0) ELSE 0 END) as nominal_berhasil,
                SUM(CASE WHEN tt.transaction_status_id != 0 THEN 1 ELSE 0 END) as qty_gagal,
                SUM(CASE WHEN tt.transaction_status_id != 0 THEN COALESCE(ttd.qty, 0) * COALESCE(ttd.harga, 0) ELSE 0 END) as nominal_gagal,
                (100.0 * COUNT(CASE WHEN tt.transaction_status_id = 0 THEN 1 ELSE NULL END) / COUNT(tt.transaction_id)) as transaksi_berhasil,
                (100.0 * COUNT(CASE WHEN tt.transaction_status_id != 0 THEN 1 ELSE NULL END) / COUNT(tt.transaction_id)) as transaksi_gagal
            ")
            ->groupBy('d.device_brand_id', 'tt.tid', 'rc.kode_cabang', 'rc.name_cabang', 'merchant.name', 'rt.keterangan', 'rtt.keterangan', 'tt.mid', 'd.tid_qris', 'rb2.name_brand');

        return GeneralRetribusiTransaction::query()->fromSub($sub, 'hewan_summary');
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
