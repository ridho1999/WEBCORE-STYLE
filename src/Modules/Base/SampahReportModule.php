<?php

namespace CoreBank\Master\Modules\Base;

use CoreBank\Master\Modules\Base\Models\WasteTransaction;
use CoreBank\Master\Modules\Contracts\ModuleContract;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Padanan dari LaporanSampahReport di project lama — detail transaksi
 * pembayaran retribusi sampah. tid_qris hanya ditampilkan untuk transaksi
 * QRIS (payment_type_id = 4), mengikuti logic asli di formatRow().
 *
 * Per baris (bukan agregat): `tt.id` langsung dipakai sebagai id
 * CursorPaginator.
 */
class SampahReportModule implements ModuleContract
{
    public function key(): string
    {
        return 'laporan_sampah';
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
            ['key' => 'payment_type_nm', 'label' => 'Jenis Transaksi', 'order' => 7, 'format' => null, 'source' => null],
            ['key' => 'tipe_bayar', 'label' => 'Tipe Transaksi', 'order' => 8, 'format' => null, 'source' => null],
            ['key' => 'self_assesment_cubic_size', 'label' => 'Kubik Sampah', 'order' => 9, 'format' => null, 'source' => null],
            ['key' => 'self_assesment_amount', 'label' => 'Tagihan Baru', 'order' => 10, 'format' => 'currency', 'source' => null],
            ['key' => 'amount', 'label' => 'Jumlah', 'order' => 11, 'format' => 'currency', 'source' => null],
            ['key' => 'username', 'label' => 'Petugas', 'order' => 12, 'format' => null, 'source' => null],
            ['key' => 'member_nm', 'label' => 'Nama Anggota', 'order' => 13, 'format' => null, 'source' => null],
            ['key' => 'member_kd', 'label' => 'Kode Anggota', 'order' => 14, 'format' => null, 'source' => null],
            ['key' => 'no_resi', 'label' => 'No Resi', 'order' => 15, 'format' => null, 'source' => null],
            ['key' => 'self_assesment_notes', 'label' => 'Notes', 'order' => 16, 'format' => null, 'source' => null],
            ['key' => 'transaction_status_desc', 'label' => 'Status', 'order' => 17, 'format' => null, 'source' => null],
        ];
    }

    public function baseQuery(): Builder
    {
        $binKreditKkpd = DB::table('config_map')->where('config_map_id', 'bin_kredit_kkpd')->value('config_map_val') ?? '';
        $idBrandMobile = DB::table('config_map')->where('config_map_id', 'id_brand_mobile')->value('config_map_val') ?? '';

        return WasteTransaction::query()
            ->from('waste_transaction as tt')
            ->leftJoin('waste_billing as wb', 'wb.transaction_id', '=', 'tt.transaction_id')
            ->leftJoin('billing_detail as bd', 'bd.id', '=', 'wb.billing_detail_id')
            ->leftJoin('merchants as merchant', 'merchant.mid', '=', 'tt.mid')
            ->leftJoin('users as u', 'u.username', '=', 'tt.user_uid')
            ->leftJoin('reff_transaction_status as rts', 'tt.transaction_status_id', '=', 'rts.transaction_status_id')
            ->leftJoin('reff_cabang as rc', 'rc.id', '=', 'merchant.cabang_id')
            ->leftJoin('reff_payment_type as rpt', 'rpt.payment_type_id', '=', 'tt.payment_type_id')
            ->leftJoin('devices as d', 'd.id', '=', 'tt.device_id')
            ->leftJoin('waste_member as wm', 'wm.id', '=', 'tt.waste_member_id')
            ->selectRaw("
                tt.id as id,
                tt.mid,
                tt.transaction_time,
                COALESCE(rc.kode_cabang, '-') as kode_cabang,
                COALESCE(NULLIF(tt.tid, ''), '-') as tid,
                (CASE WHEN tt.payment_type_id = 4 THEN COALESCE(NULLIF(d.tid_qris, ''), '-') ELSE '' END) as tid_qris,
                COALESCE(merchant.name, '-') as merchant_nm,
                COALESCE(rpt.payment_type_nm, '-') as payment_type_nm,
                COALESCE(rts.transaction_status_desc, '-') as transaction_status_desc,
                COALESCE(u.username, '-') as username,
                COALESCE(tt.no_resi, '-') as no_resi,
                COALESCE(wm.member_nm, '-') as member_nm,
                COALESCE(wm.member_kd, '-') as member_kd,
                COALESCE(bd.self_assesment_notes, '-') as self_assesment_notes,
                COALESCE(NULLIF(bd.self_assesment_amount, 0), 0) as self_assesment_amount,
                COALESCE(NULLIF(bd.self_assesment_cubic_size, 0), 0) as self_assesment_cubic_size,
                COALESCE(NULLIF(tt.amount, 0), 0) as amount,
                (CASE WHEN CAST(d.device_brand_id AS TEXT) = '{$idBrandMobile}' THEN 'MOBILE' ELSE 'EDC' END) as name_brand,
                (CASE
                    WHEN rpt.payment_type_id = 2 AND tt.card_no LIKE '%{$binKreditKkpd}%' THEN 'Transaksi Kredit Bank Daerah'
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
            ['key' => 'tt.mid', 'label' => 'Merchant', 'type' => 'text'],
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
