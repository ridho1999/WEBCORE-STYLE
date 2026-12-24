<?php

namespace CoreBank\Master\Modules\Base;

use CoreBank\Master\Modules\Base\Models\TransferTransaction;
use CoreBank\Master\Modules\Contracts\ModuleContract;
use Illuminate\Database\Eloquent\Builder;

/**
 * Padanan dari LaporanSamsatV2Report di project lama — detail transaksi
 * khusus service_id '800555'. Catatan: di source lama, klasifikasi
 * tipe_bayar dan perhitungan fee_mdr (ada di LaporanSaleReport) betul-betul
 * DIKOMENTARI (dimatikan), bukan sekadar belum dipakai di titleColumns()/
 * columns() — jadi sengaja TIDAK diporting di sini, mengikuti apa yang
 * benar-benar berjalan di production, bukan kode mati.
 *
 * Per baris (bukan agregat): `tt.id` langsung dipakai sebagai id
 * CursorPaginator, sama seperti SaleReportModule.
 */
class SamsatV2ReportModule implements ModuleContract
{
    public function key(): string
    {
        return 'laporan_samsat_v2';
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
            ['key' => 'cardholder_name', 'label' => 'Nama Pemegang Kartu', 'order' => 10, 'format' => null, 'source' => null],
        ];
    }

    public function baseQuery(): Builder
    {
        return TransferTransaction::query()
            ->from('transfer_transaction as tt')
            ->join('service as s', 'tt.service_id', '=', 's.service_id')
            ->leftJoin('reff_transaction_status as rts', 'tt.transaction_status_id', '=', 'rts.transaction_status_id')
            ->leftJoin('merchants as merchant', 'merchant.mid', '=', 'tt.mid')
            ->leftJoin('reff_cabang as rc', 'rc.id', '=', 'merchant.cabang_id')
            ->leftJoin('devices as d', 'd.id', '=', 'tt.device_id')
            ->leftJoin('transaction as t2', 't2.transaction_id', '=', 'tt.transaction_id')
            ->where('tt.service_id', '800555')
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
