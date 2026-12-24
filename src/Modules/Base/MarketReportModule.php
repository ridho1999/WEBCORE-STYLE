<?php

namespace CoreBank\Master\Modules\Base;

use CoreBank\Master\Modules\Base\Models\PasarTransaction;
use CoreBank\Master\Modules\Contracts\ModuleContract;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Padanan dari LaporanMarketReport di project lama — detail transaksi pasar
 * (retribusi pedagang pasar), digabung dengan tagihan (pasar_billing +
 * billing_detail, lewat pb.transaction_id = pt.transaction_id -- bukan
 * lewat billing_id, sesuai project lama), toko, petugas (users) dan tipe
 * pembayaran. Klasifikasi tipe_bayar dan name_brand memakai pola yang sama
 * (BIN '627653'/config_map 'bin_kredit_kkpd', config_map 'id_brand_mobile')
 * dengan modul lain di tier ini.
 *
 * Per baris (bukan agregat): `pt.id` langsung dipakai sebagai id
 * CursorPaginator.
 */
class MarketReportModule implements ModuleContract
{
    public function key(): string
    {
        return 'laporan_market';
    }

    public function columns(): array
    {
        return [
            ['key' => 'transaction_time', 'label' => 'Waktu Transaksi', 'order' => 1, 'format' => 'datetime', 'source' => null],
            ['key' => 'kode_cabang', 'label' => 'Kode Cabang', 'order' => 2, 'format' => null, 'source' => null],
            ['key' => 'merchant_nm', 'label' => 'Nama Merchant', 'order' => 3, 'format' => null, 'source' => null],
            ['key' => 'tid', 'label' => 'Terminal ID', 'order' => 4, 'format' => null, 'source' => null],
            ['key' => 'tid_qris', 'label' => 'TID QRIS', 'order' => 5, 'format' => null, 'source' => null],
            ['key' => 'name_brand', 'label' => 'Brand', 'order' => 6, 'format' => null, 'source' => null],
            ['key' => 'username', 'label' => 'Petugas', 'order' => 7, 'format' => null, 'source' => null],
            ['key' => 'toko_nm', 'label' => 'Toko', 'order' => 8, 'format' => null, 'source' => null],
            ['key' => 'self_assesment_cubic_size', 'label' => 'Petak Toko', 'order' => 9, 'format' => null, 'source' => null],
            ['key' => 'self_assesment_amount', 'label' => 'Tagihan Baru', 'order' => 10, 'format' => 'currency', 'source' => null],
            ['key' => 'payment_type_nm', 'label' => 'Jenis Transaksi', 'order' => 11, 'format' => null, 'source' => null],
            ['key' => 'tipe_bayar', 'label' => 'Tipe Layanan', 'order' => 12, 'format' => null, 'source' => null],
            ['key' => 'amount', 'label' => 'Jumlah', 'order' => 13, 'format' => 'currency', 'source' => null],
            ['key' => 'no_resi', 'label' => 'No Resi', 'order' => 14, 'format' => null, 'source' => null],
            ['key' => 'self_assesment_notes', 'label' => 'Notes', 'order' => 15, 'format' => null, 'source' => null],
            ['key' => 'transaction_status_desc', 'label' => 'Status', 'order' => 16, 'format' => null, 'source' => null],
        ];
    }

    public function baseQuery(): Builder
    {
        $binKreditKkpd = DB::table('config_map')->where('config_map_id', 'bin_kredit_kkpd')->value('config_map_val') ?? '';
        $idBrandMobile = DB::table('config_map')->where('config_map_id', 'id_brand_mobile')->value('config_map_val') ?? '';

        return PasarTransaction::query()
            ->from('pasar_transaction as pt')
            ->leftJoin('pasar_billing as pb', 'pb.transaction_id', '=', 'pt.transaction_id')
            ->leftJoin('billing_detail as bd', 'bd.id', '=', 'pb.billing_detail_id')
            ->leftJoin('merchants as merchant', 'merchant.mid', '=', 'pt.mid')
            ->leftJoin('users as u', 'u.username', '=', 'pt.user_uid')
            ->leftJoin('reff_transaction_status as rts', 'pt.transaction_status_id', '=', 'rts.transaction_status_id')
            ->leftJoin('toko as t', 't.id', '=', 'pt.toko_id')
            ->leftJoin('reff_payment_type as rpt', 'pt.payment_type_id', '=', 'rpt.payment_type_id')
            ->leftJoin('reff_cabang as rc', 'rc.id', '=', 'merchant.cabang_id')
            ->leftJoin('devices as d', 'd.id', '=', 'pt.device_id')
            ->selectRaw("
                pt.id as id,
                pt.mid,
                pt.transaction_time,
                COALESCE(rc.kode_cabang, '-') as kode_cabang,
                COALESCE(merchant.name, '-') as merchant_nm,
                COALESCE(NULLIF(pt.tid, ''), '-') as tid,
                (CASE WHEN pt.payment_type_id = 4 THEN COALESCE(NULLIF(d.tid_qris, ''), '-') ELSE '' END) as tid_qris,
                (CASE WHEN CAST(d.device_brand_id AS TEXT) = '{$idBrandMobile}' THEN 'MOBILE' ELSE 'EDC' END) as name_brand,
                COALESCE(u.username, '-') as username,
                COALESCE(t.toko_nm, '-') as toko_nm,
                COALESCE(bd.self_assesment_notes, '') as self_assesment_notes,
                COALESCE(NULLIF(bd.self_assesment_amount, 0), 0) as self_assesment_amount,
                COALESCE(NULLIF(bd.self_assesment_cubic_size, 0), 0) as self_assesment_cubic_size,
                COALESCE(NULLIF(pb.amount, 0), 0) as amount,
                COALESCE(pt.no_resi, '-') as no_resi,
                COALESCE(rts.transaction_status_desc, '-') as transaction_status_desc,
                COALESCE(rpt.payment_type_nm, '-') as payment_type_nm,
                (CASE
                    WHEN pt.payment_type_id = 2 AND pt.card_no LIKE '{$binKreditKkpd}%' THEN 'Transaksi Kredit Bank Daerah'
                    WHEN pt.payment_type_id = 2 AND pt.card_no LIKE '627653%' THEN 'Debit On Us'
                    WHEN pt.payment_type_id = 2 THEN 'Debit Off Us'
                    WHEN pt.payment_type_id = 8 AND pt.card_no LIKE '627653%' THEN 'Kartu Kredit On Us'
                    WHEN pt.payment_type_id = 8 THEN 'Kartu Kredit Off Us'
                    WHEN pt.payment_type_id = 4 THEN 'QRIS'
                    ELSE 'Tunai'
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
            ['key' => 'pt.transaction_status_id', 'label' => 'Status', 'type' => 'text'],
            ['key' => 'pt.payment_type_id', 'label' => 'Tipe Transaksi', 'type' => 'text'],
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
