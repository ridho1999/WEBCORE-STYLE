<?php

namespace CoreBank\Master\Modules\Base;

use CoreBank\Master\Modules\Base\Models\PurchaseTransaction;
use CoreBank\Master\Modules\Contracts\ModuleContract;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Padanan dari LaporanPurchaseReport di project lama — detail transaksi
 * pembelian (pulsa/token listrik/dll), dengan klasifikasi tipe_bayar
 * berdasar BIN kartu (konstanta '627653' dan config_map 'bin_kredit_kkpd'
 * dari project lama, dipertahankan apa adanya) dan name_brand lewat
 * config_map 'id_brand_mobile' (pola yang sama dengan modul lain di tier
 * ini).
 *
 * Per baris (bukan agregat): `pt.id` langsung dipakai sebagai id
 * CursorPaginator.
 */
class PurchaseReportModule implements ModuleContract
{
    public function key(): string
    {
        return 'laporan_purchase';
    }

    public function columns(): array
    {
        return [
            ['key' => 'transaction_time', 'label' => 'Waktu Pembelian', 'order' => 1, 'format' => 'datetime', 'source' => null],
            ['key' => 'kode_cabang', 'label' => 'Kode Cabang', 'order' => 2, 'format' => null, 'source' => null],
            ['key' => 'merchant_nm', 'label' => 'Nama Merchant', 'order' => 3, 'format' => null, 'source' => null],
            ['key' => 'amount', 'label' => 'Jumlah', 'order' => 4, 'format' => 'currency', 'source' => null],
            ['key' => 'fee', 'label' => 'Biaya Admin', 'order' => 5, 'format' => 'currency', 'source' => null],
            ['key' => 'nett_mdr', 'label' => 'Fee Based NTT', 'order' => 6, 'format' => 'currency', 'source' => null],
            ['key' => 'fee_agent', 'label' => 'Fee Based Agent', 'order' => 7, 'format' => 'currency', 'source' => null],
            ['key' => 'account_number', 'label' => 'No Akun', 'order' => 8, 'format' => null, 'source' => null],
            ['key' => 'phone_no', 'label' => 'Idpel', 'order' => 9, 'format' => null, 'source' => null],
            ['key' => 'product_group_name', 'label' => 'Nama Grup Produk', 'order' => 10, 'format' => null, 'source' => null],
            ['key' => 'no_resi', 'label' => 'No Resi', 'order' => 11, 'format' => null, 'source' => null],
            ['key' => 'tid', 'label' => 'Terminal ID', 'order' => 12, 'format' => null, 'source' => null],
            ['key' => 'name_brand', 'label' => 'Brand', 'order' => 13, 'format' => null, 'source' => null],
            ['key' => 'tipe_bayar', 'label' => 'Tipe Layanan', 'order' => 14, 'format' => null, 'source' => null],
            ['key' => 'transaction_status_desc', 'label' => 'Status', 'order' => 15, 'format' => null, 'source' => null],
        ];
    }

    public function baseQuery(): Builder
    {
        $binKreditKkpd = DB::table('config_map')->where('config_map_id', 'bin_kredit_kkpd')->value('config_map_val') ?? '';
        $idBrandMobile = DB::table('config_map')->where('config_map_id', 'id_brand_mobile')->value('config_map_val') ?? '';

        return PurchaseTransaction::query()
            ->from('purchase_transaction as pt')
            ->leftJoin('merchants as merchant', 'merchant.mid', '=', 'pt.mid')
            ->leftJoin('reff_cabang as rc', 'rc.id', '=', 'merchant.cabang_id')
            ->leftJoin('reff_transaction_status as rts', 'pt.transaction_status_id', '=', 'rts.transaction_status_id')
            ->leftJoin('product_group as pg', 'pg.product_group_id', '=', 'pt.product_group_id')
            ->leftJoin('devices as d', 'd.id', '=', 'pt.device_id')
            ->selectRaw("
                pt.id as id,
                pt.mid,
                pt.transaction_time,
                COALESCE(rc.kode_cabang, '-') as kode_cabang,
                COALESCE(merchant.name, '-') as merchant_nm,
                COALESCE(NULLIF(pt.amount, 0), 0) as amount,
                COALESCE(NULLIF(pt.fee, 0), 0) as fee,
                COALESCE(NULLIF(pt.nett_mdr, 0), 0) as nett_mdr,
                COALESCE(NULLIF(pt.fee_agent, 0), 0) as fee_agent,
                COALESCE(pt.account_number, '-') as account_number,
                COALESCE(pt.phone_no, '-') as phone_no,
                COALESCE(pt.no_resi, '-') as no_resi,
                COALESCE(NULLIF(pt.tid, ''), '-') as tid,
                (CASE WHEN CAST(d.device_brand_id AS TEXT) = '{$idBrandMobile}' THEN 'MOBILE' ELSE 'EDC' END) as name_brand,
                COALESCE(rts.transaction_status_desc, '-') as transaction_status_desc,
                COALESCE(pg.product_group_name, '-') as product_group_name,
                (CASE
                    WHEN pt.card_no LIKE '{$binKreditKkpd}%' THEN 'Transaksi Kredit Bank Daerah'
                    WHEN pt.card_no LIKE '627653%' THEN 'Transaksi On Us'
                    ELSE 'Transaksi Off Us'
                END) as tipe_bayar
            ")
            ->orderBy('rc.kode_cabang')
            ->orderByDesc('pt.transaction_time');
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
        return [
            ['key' => 'pt.mid', 'label' => 'Merchant', 'type' => 'text'],
        ];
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
