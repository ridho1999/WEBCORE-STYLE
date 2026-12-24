<?php

namespace CoreBank\Master\Modules\Base;

use CoreBank\Master\Modules\Base\Models\GeneralRetribusiTransaction;
use CoreBank\Master\Modules\Contracts\ModuleContract;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Padanan dari LaporanRetribusiCustomReport di project lama — detail
 * transaksi retribusi umum (kategori reff_general.type_retribusi =
 * 'common': retribusi pasar/kios dan sejenisnya, bukan retribusi hewan).
 * total_amount dihitung dari qty * harga (presisi desimal; project lama
 * meng-cast ke int sebelum mengalikan di formatRow(), tapi itu adalah
 * pembulatan presentasi PHP, bukan logic bisnis -- di sini dihitung di
 * SQL tanpa pembulatan paksa).
 *
 * Per baris (bukan agregat): `tt.id` langsung dipakai sebagai id
 * CursorPaginator.
 */
class RetribusiCustomReportModule implements ModuleContract
{
    public function key(): string
    {
        return 'laporan_retribusi_custom';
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
            ['key' => 'kategori', 'label' => 'Kategori', 'order' => 10, 'format' => null, 'source' => null],
            ['key' => 'jenis', 'label' => 'Jenis', 'order' => 11, 'format' => null, 'source' => null],
            ['key' => 'harga', 'label' => 'Harga Retribusi', 'order' => 12, 'format' => 'currency', 'source' => null],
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

        return GeneralRetribusiTransaction::query()
            ->from('general_retribusi_transaction as tt')
            ->leftJoin('general_retribusi_transaction_detail as ttd', 'tt.transaction_id', '=', 'ttd.transaction_id')
            ->leftJoin('merchant_general_retribusi_type as mtt', 'mtt.id', '=', 'ttd.merchant_general_retribusi_type_id')
            ->leftJoin('reff_general as rt', 'mtt.general_id', '=', 'rt.general_id')
            ->leftJoin('reff_general_type as rtt', 'mtt.general_type_id', '=', 'rtt.general_type_id')
            ->leftJoin('reff_payment_type as rpt', 'rpt.payment_type_id', '=', 'tt.payment_type_id')
            ->leftJoin('merchants as merchant', 'merchant.mid', '=', 'tt.mid')
            ->leftJoin('reff_cabang as rc', 'rc.id', '=', 'merchant.cabang_id')
            ->leftJoin('users as u', 'u.username', '=', 'tt.user_uid')
            ->leftJoin('reff_transaction_status as rts', 'tt.transaction_status_id', '=', 'rts.transaction_status_id')
            ->leftJoin('devices as d', 'd.id', '=', 'tt.device_id')
            ->where('rt.type_retribusi', '=', 'common')
            ->selectRaw("
                tt.id as id,
                tt.mid,
                tt.transaction_time,
                COALESCE(rc.kode_cabang, '-') as kode_cabang,
                COALESCE(merchant.name, '-') as merchant_nm,
                COALESCE(NULLIF(tt.tid, ''), '-') as tid,
                COALESCE(NULLIF(d.tid_qris, ''), '-') as tid_qris,
                (CASE WHEN CAST(d.device_brand_id AS TEXT) = '{$idBrandMobile}' THEN 'MOBILE' ELSE 'EDC' END) as name_brand,
                COALESCE(u.username, '-') as username,
                COALESCE(tt.no_resi, '-') as no_resi,
                COALESCE(rt.keterangan, '-') as kategori,
                COALESCE(rtt.keterangan, '-') as jenis,
                COALESCE(ttd.harga, 0) as harga,
                COALESCE(ttd.qty, 0) as qty,
                COALESCE(ttd.qty, 0) * COALESCE(ttd.harga, 0) as total_amount,
                COALESCE(rpt.payment_type_nm, '-') as payment_type_nm,
                (CASE
                    WHEN rpt.payment_type_id = 2 AND tt.card_no LIKE '{$binKreditKkpd}%' THEN 'Transaksi Kredit Bank Daerah'
                    WHEN rpt.payment_type_id = 2 AND tt.card_no LIKE '627653%' THEN 'Debit On Us'
                    WHEN rpt.payment_type_id = 2 THEN 'Debit Off Us'
                    WHEN rpt.payment_type_id = 8 AND tt.card_no NOT LIKE '{$binKreditKkpd}%' THEN 'Transaksi Kredit'
                    WHEN rpt.payment_type_id = 4 THEN 'QRIS'
                    ELSE 'Tunai'
                END) as tipe_bayar,
                COALESCE(rts.transaction_status_desc, '-') as transaction_status_desc
            ")
            ->orderBy('rc.kode_cabang')
            ->orderByDesc('tt.transaction_time');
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
            ['key' => 'tt.transaction_status_id', 'label' => 'Status', 'type' => 'text'],
            ['key' => 'tt.payment_type_id', 'label' => 'Tipe Transaksi', 'type' => 'text'],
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
