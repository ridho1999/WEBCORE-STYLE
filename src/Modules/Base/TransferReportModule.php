<?php

namespace CoreBank\Master\Modules\Base;

use CoreBank\Master\Modules\Base\Models\TransferTransaction;
use CoreBank\Master\Modules\Contracts\ModuleContract;
use Illuminate\Database\Eloquent\Builder;

/**
 * Padanan dari LaporanTransferReport di project lama — detail transaksi
 * transfer antar bank (service.service_group IN ('transfer','antarbank'),
 * dikumpulkan jadi satu kategori "trf" yang sama dengan RekapTrxReportModule
 * di grup "transaction"), dengan tujuan transfer (bank_code -> reff_bank)
 * dan rekening tujuan.
 *
 * Catatan: join ke `responsecode` (deskripsi kode respons switching) di
 * project lama murni presentasi (kolom tambahan di tabel UI), sama seperti
 * yang sudah disederhanakan/dihilangkan di PaymentReportModule grup
 * "transaction" -- tidak dibawa ke sini.
 *
 * Per baris (bukan agregat): `tt.id` langsung dipakai sebagai id
 * CursorPaginator.
 */
class TransferReportModule implements ModuleContract
{
    public function key(): string
    {
        return 'laporan_transfer';
    }

    public function columns(): array
    {
        return [
            ['key' => 'transaction_time', 'label' => 'Waktu Transaksi', 'order' => 1, 'format' => 'datetime', 'source' => null],
            ['key' => 'kode_cabang', 'label' => 'Kode Cabang', 'order' => 2, 'format' => null, 'source' => null],
            ['key' => 'merchant_nm', 'label' => 'Nama Merchant', 'order' => 3, 'format' => null, 'source' => null],
            ['key' => 'tid', 'label' => 'TID', 'order' => 4, 'format' => null, 'source' => null],
            ['key' => 'account_number', 'label' => 'Rekening Sumber', 'order' => 5, 'format' => null, 'source' => null],
            ['key' => 'bank_name', 'label' => 'Bank Tujuan', 'order' => 6, 'format' => null, 'source' => null],
            ['key' => 'dest_acct_no', 'label' => 'Rekening Tujuan', 'order' => 7, 'format' => null, 'source' => null],
            ['key' => 'dest_name', 'label' => 'Nama Tujuan', 'order' => 8, 'format' => null, 'source' => null],
            ['key' => 'amount', 'label' => 'Nominal', 'order' => 9, 'format' => 'currency', 'source' => null],
            ['key' => 'fee', 'label' => 'Fee', 'order' => 10, 'format' => 'currency', 'source' => null],
            ['key' => 'transaction_status_desc', 'label' => 'Status', 'order' => 11, 'format' => null, 'source' => null],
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
            ->leftJoin('reff_bank as rb', 'rb.bank_code', '=', 'tt.bank_code')
            ->whereIn('s.service_group', ['transfer', 'antarbank'])
            ->selectRaw("
                tt.id as id,
                tt.transaction_time,
                tt.mid,
                COALESCE(rc.kode_cabang, '-') as kode_cabang,
                COALESCE(merchant.name, '-') as merchant_nm,
                COALESCE(NULLIF(tt.tid, ''), '-') as tid,
                COALESCE(tt.account_number, '-') as account_number,
                COALESCE(rb.bank_name, '-') as bank_name,
                COALESCE(tt.dest_acct_no, '-') as dest_acct_no,
                COALESCE(tt.dest_name, '-') as dest_name,
                COALESCE(NULLIF(tt.amount, 0), 0) as amount,
                COALESCE(tt.fee, 0) as fee,
                COALESCE(rts.transaction_status_desc, '-') as transaction_status_desc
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
