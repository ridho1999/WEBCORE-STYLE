<?php

namespace CoreBank\Master\Modules\Base;

use CoreBank\Master\Modules\Base\Models\TransferTransaction;
use CoreBank\Master\Modules\Contracts\ModuleContract;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Padanan dari LaporanSaleReport di project lama — detail transaksi sale
 * (service.service_group = 'sale') per baris transaksi, dengan klasifikasi
 * tipe_bayar (on-us KKI/on-us NTT/off-us berdasar BIN kartu) dan fee_mdr
 * (sama persis dengan logika FeebasedMdrReportModule, dihitung per baris
 * bukan agregat). cardholder_name diambil dari tabel `transaction` (ledger
 * generik) lewat transaction_id yang sama, mengikuti project lama.
 *
 * Laporan per baris (bukan agregat) sehingga `tt.id` (PK asli
 * transfer_transaction) langsung dipakai sebagai id CursorPaginator — tidak
 * perlu ROW_NUMBER() sintetis seperti laporan agregat lainnya di tier ini.
 */
class SaleReportModule implements ModuleContract
{
    public function key(): string
    {
        return 'laporan_sale';
    }

    public function columns(): array
    {
        return [
            ['key' => 'transaction_time', 'label' => 'Waktu Transaksi', 'order' => 1, 'format' => 'datetime', 'source' => null],
            ['key' => 'kode_cabang', 'label' => 'Kode Cabang', 'order' => 2, 'format' => null, 'source' => null],
            ['key' => 'merchant_nm', 'label' => 'Nama Merchant', 'order' => 3, 'format' => null, 'source' => null],
            ['key' => 'tid', 'label' => 'TID', 'order' => 4, 'format' => null, 'source' => null],
            ['key' => 'tid_qris', 'label' => 'TID QRIS', 'order' => 5, 'format' => null, 'source' => null],
            ['key' => 'amount', 'label' => 'Nominal', 'order' => 6, 'format' => 'currency', 'source' => null],
            ['key' => 'service_name', 'label' => 'Layanan', 'order' => 7, 'format' => null, 'source' => null],
            ['key' => 'transaction_status_desc', 'label' => 'Status', 'order' => 8, 'format' => null, 'source' => null],
            ['key' => 'card_no', 'label' => 'Nomor Kartu', 'order' => 9, 'format' => null, 'source' => null],
            ['key' => 'tipe_bayar', 'label' => 'Tipe Bayar', 'order' => 10, 'format' => null, 'source' => null],
            ['key' => 'fee_mdr', 'label' => 'Fee MDR', 'order' => 11, 'format' => 'currency', 'source' => null],
            ['key' => 'cardholder_name', 'label' => 'Nama Pemegang Kartu', 'order' => 12, 'format' => null, 'source' => null],
        ];
    }

    public function baseQuery(): Builder
    {
        $binKreditKkpd = DB::table('config_map')->where('config_map_id', 'bin_kredit_kkpd')->value('config_map_val') ?? '';
        $binNtt = DB::table('config_map')->where('config_map_id', 'bin_ntt')->value('config_map_val') ?? '';
        $qrisNtt = DB::table('config_map')->where('config_map_id', 'qris_ntt')->value('config_map_val') ?? '';

        return TransferTransaction::query()
            ->from('transfer_transaction as tt')
            ->join('service as s', 'tt.service_id', '=', 's.service_id')
            ->leftJoin('reff_transaction_status as rts', 'tt.transaction_status_id', '=', 'rts.transaction_status_id')
            ->leftJoin('merchants as merchant', 'merchant.mid', '=', 'tt.mid')
            ->leftJoin('reff_cabang as rc', 'rc.id', '=', 'merchant.cabang_id')
            ->leftJoin('reff_business_type as rbt', 'rbt.id', '=', 'merchant.business_type_id')
            ->leftJoin('devices as d', 'd.id', '=', 'tt.device_id')
            ->leftJoin('transaction as t2', 't2.transaction_id', '=', 'tt.transaction_id')
            ->where('s.service_group', 'sale')
            ->selectRaw("
                tt.id as id,
                tt.transaction_time,
                tt.mid,
                COALESCE(rc.kode_cabang, '-') as kode_cabang,
                COALESCE(merchant.name, '-') as merchant_nm,
                COALESCE(NULLIF(tt.tid, ''), '-') as tid,
                COALESCE(NULLIF(d.tid_qris, ''), '-') as tid_qris,
                COALESCE(NULLIF(tt.amount, 0), 0) as amount,
                COALESCE(s.service_name, '-') as service_name,
                COALESCE(rts.transaction_status_desc, '-') as transaction_status_desc,
                COALESCE(tt.card_no, '-') as card_no,
                CASE
                    WHEN tt.card_no LIKE '{$binKreditKkpd}%' THEN 'Transaksi On Us - KKI'
                    WHEN tt.card_no LIKE '{$binNtt}%' THEN 'Transaksi On Us'
                    ELSE 'Transaksi Off Us'
                END as tipe_bayar,
                CASE
                    WHEN tt.service_id = '800001' AND tt.card_no LIKE '{$binNtt}%' THEN 0.0015 * tt.amount
                    WHEN tt.service_id = '800001' AND tt.card_no NOT LIKE '{$binNtt}%' THEN 0.0045 * tt.amount
                    WHEN tt.service_id = '800031' AND tt.bit48 LIKE '%{$qrisNtt}%' AND rbt.id != 1 THEN rbt.percentage * tt.amount
                    WHEN tt.service_id = '800031' AND tt.bit48 LIKE '%{$qrisNtt}%' AND rbt.id = 1 AND tt.amount > 500000 THEN rbt.percentage * tt.amount
                    WHEN tt.service_id = '800031' AND tt.bit48 NOT LIKE '%{$qrisNtt}%' THEN 0.0045 * tt.amount
                    WHEN tt.service_id = '800081' THEN 0.02 * tt.amount
                    ELSE 0
                END as fee_mdr,
                COALESCE(t2.cardholder_name, '-') as cardholder_name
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
            ['key' => 'mid', 'label' => 'Merchant', 'type' => 'text'],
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
