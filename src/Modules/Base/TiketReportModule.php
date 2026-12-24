<?php

namespace CoreBank\Master\Modules\Base;

use CoreBank\Master\Modules\Base\Models\TicketTransaction;
use CoreBank\Master\Modules\Contracts\ModuleContract;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Padanan dari LaporanTiketReport di project lama — detail transaksi
 * penjualan tiket (wisata/parkir dsb), dengan kategori (reff_ticket) dan
 * tipe (reff_ticket_type) tiket lewat tabel pivot merchant_ticket_type.
 *
 * Base class legacy (BaseLaporanTiketReport::baseQuery()) mengalias
 * rt.keterangan dan rtt.keterangan sama-sama sebagai "keterangan" --
 * tabrakan nama properti PHP yang sama persis seperti bug di
 * LaporanRetribusiHewanReport (grup 8). Tapi subclass MASTER
 * (LaporanTiketReport::query()) menimpa select dasar lewat addSelect()
 * dengan dua key terpisah (ticket_cat, ticket_type) sebelum query
 * dieksekusi -- jadi bug di base class sudah "diperbaiki sendiri" oleh
 * override-nya sebelum sempat berakibat. Diporting langsung sebagai dua
 * kolom terpisah (ticket_cat, ticket_type), tanpa duplikasi.
 *
 * total_amount (qty * harga) dihitung di PHP (formatRow()) di project
 * lama -- diporting sebagai perkalian di SQL.
 *
 * Per baris (bukan agregat): `tt.id` langsung dipakai sebagai id
 * CursorPaginator.
 */
class TiketReportModule implements ModuleContract
{
    public function key(): string
    {
        return 'laporan_tiket';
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
            ['key' => 'mid', 'label' => 'Merchant ID', 'order' => 8, 'format' => null, 'source' => null],
            ['key' => 'no_resi', 'label' => 'No Resi', 'order' => 9, 'format' => null, 'source' => null],
            ['key' => 'ticket_cat', 'label' => 'Kategori', 'order' => 10, 'format' => null, 'source' => null],
            ['key' => 'ticket_type', 'label' => 'Jenis', 'order' => 11, 'format' => null, 'source' => null],
            ['key' => 'harga', 'label' => 'Harga Tiket', 'order' => 12, 'format' => 'currency', 'source' => null],
            ['key' => 'qty', 'label' => 'Qty', 'order' => 13, 'format' => null, 'source' => null],
            ['key' => 'total_amount', 'label' => 'Total Jumlah', 'order' => 14, 'format' => 'currency', 'source' => null],
            ['key' => 'payment_type_nm', 'label' => 'Jenis Transaksi', 'order' => 15, 'format' => null, 'source' => null],
            ['key' => 'tipe_bayar', 'label' => 'Tipe Transaksi', 'order' => 16, 'format' => null, 'source' => null],
            ['key' => 'transaction_status_desc', 'label' => 'Status', 'order' => 17, 'format' => null, 'source' => null],
        ];
    }

    public function baseQuery(): Builder
    {
        $binKreditKkpd = DB::table('config_map')->where('config_map_id', 'bin_kredit_kkpd')->value('config_map_val') ?? '';
        $idBrandMobile = DB::table('config_map')->where('config_map_id', 'id_brand_mobile')->value('config_map_val') ?? '';

        return TicketTransaction::query()
            ->from('ticket_transaction as tt')
            ->leftJoin('ticket_transaction_detail as ttd', 'ttd.transaction_id', '=', 'tt.transaction_id')
            ->leftJoin('merchant_ticket_type as mtt', 'mtt.mttid', '=', 'ttd.mttid')
            ->leftJoin('reff_ticket as rt', 'rt.ticket_id', '=', 'mtt.ticket_id')
            ->leftJoin('reff_ticket_type as rtt', 'rtt.ticket_type_id', '=', 'mtt.ticket_type_id')
            ->leftJoin('reff_payment_type as rpt', 'rpt.payment_type_id', '=', 'tt.payment_type_id')
            ->leftJoin('merchants as merchant', 'merchant.mid', '=', 'tt.mid')
            ->leftJoin('reff_cabang as rc', 'rc.id', '=', 'merchant.cabang_id')
            ->leftJoin('users as u', 'u.username', '=', 'tt.user_uid')
            ->leftJoin('reff_transaction_status as rts', 'rts.transaction_status_id', '=', 'tt.transaction_status_id')
            ->leftJoin('devices as d', 'd.id', '=', 'tt.device_id')
            ->selectRaw("
                tt.id as id,
                tt.transaction_time,
                COALESCE(rc.kode_cabang, '-') as kode_cabang,
                COALESCE(merchant.name, '-') as merchant_nm,
                COALESCE(NULLIF(tt.tid, ''), '-') as tid,
                COALESCE(NULLIF(d.tid_qris, ''), '-') as tid_qris,
                (CASE WHEN CAST(d.device_brand_id AS TEXT) = '{$idBrandMobile}' THEN 'MOBILE' ELSE 'EDC' END) as name_brand,
                COALESCE(u.username, '-') as username,
                COALESCE(tt.mid, '-') as mid,
                COALESCE(tt.no_resi, '-') as no_resi,
                COALESCE(rt.keterangan, '-') as ticket_cat,
                COALESCE(rtt.keterangan, '-') as ticket_type,
                COALESCE(NULLIF(ttd.harga, 0), 0) as harga,
                COALESCE(NULLIF(ttd.qty, 0), 0) as qty,
                COALESCE(ttd.qty * ttd.harga, 0) as total_amount,
                COALESCE(rpt.payment_type_nm, '-') as payment_type_nm,
                COALESCE(rts.transaction_status_desc, '-') as transaction_status_desc,
                (CASE
                    WHEN rpt.payment_type_id = 2 AND tt.card_no LIKE '{$binKreditKkpd}%' THEN 'Transaksi Kredit Bank Daerah'
                    WHEN rpt.payment_type_id = 2 AND tt.card_no LIKE '627653%' THEN 'Debit On Us'
                    WHEN rpt.payment_type_id = 2 THEN 'Debit Off Us'
                    WHEN rpt.payment_type_id = 8 AND tt.card_no LIKE '627653%' THEN 'Kartu Kredit On Us'
                    WHEN rpt.payment_type_id = 8 THEN 'Kartu Kredit Off Us'
                    WHEN rpt.payment_type_id = 4 THEN 'QRIS'
                    ELSE 'Tunai'
                END) as tipe_bayar
            ");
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
            // TextFilterApplier::apply() tidak qualify kolom dengan alias tabel,
            // jadi filter key memakai alias eksplisit untuk menghindari error
            // "ambiguous column name" bila ada kolom bernama sama di tabel join.
            ['key' => 'tt.mid', 'label' => 'Merchant', 'type' => 'text'],
            ['key' => 'tt.transaction_status_id', 'label' => 'Status', 'type' => 'text'],
            ['key' => 'tt.payment_type_id', 'label' => 'Jenis Transaksi', 'type' => 'text'],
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
