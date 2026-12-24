<?php

namespace CoreBank\Master\Modules\Base;

use CoreBank\Master\Modules\Base\Models\EpajakTransaction;
use CoreBank\Master\Modules\Contracts\ModuleContract;
use Illuminate\Database\Eloquent\Builder;

/**
 * Padanan dari LaporanEpajakReport di project lama — detail transaksi
 * e-pajak daerah (SPTPD). "Nomor SPTPD" diekstrak dari JSON mentah
 * resp_inquiry_json (key "Nomor") lewat json_extract(), mengikuti logic
 * formatRow() asli. Status dihitung dari kombinasi transaction_status_id
 * dan kalteng_sync_status: sukses (status_id=0) tapi belum sinkron
 * (kalteng_sync_status!=0) tetap ditandai "TERTUNDA", bukan "BERHASIL" --
 * logic bisnis nyata, bukan presentasi, jadi diporting persis.
 *
 * Per baris (bukan agregat): `et.id` langsung dipakai sebagai id
 * CursorPaginator.
 */
class EpajakReportModule implements ModuleContract
{
    public function key(): string
    {
        return 'laporan_epajak';
    }

    public function columns(): array
    {
        return [
            ['key' => 'transaction_time', 'label' => 'Waktu Transaksi', 'order' => 1, 'format' => 'datetime', 'source' => null],
            ['key' => 'kode_cabang', 'label' => 'Kode Cabang', 'order' => 2, 'format' => null, 'source' => null],
            ['key' => 'name_cabang', 'label' => 'Nama Cabang', 'order' => 3, 'format' => null, 'source' => null],
            ['key' => 'merchant_nm', 'label' => 'Nama Merchant', 'order' => 4, 'format' => null, 'source' => null],
            ['key' => 'username', 'label' => 'Nama Petugas', 'order' => 5, 'format' => null, 'source' => null],
            ['key' => 'mid', 'label' => 'MID', 'order' => 6, 'format' => null, 'source' => null],
            ['key' => 'tid', 'label' => 'TID', 'order' => 7, 'format' => null, 'source' => null],
            ['key' => 'id_billing', 'label' => 'ID Billing', 'order' => 8, 'format' => null, 'source' => null],
            ['key' => 'nomor_sptpd', 'label' => 'Nomor SPTPD', 'order' => 9, 'format' => null, 'source' => null],
            ['key' => 'resp_kode_pajak', 'label' => 'Kode Pajak', 'order' => 10, 'format' => null, 'source' => null],
            ['key' => 'kode_kabupaten', 'label' => 'Kode Kabupaten', 'order' => 11, 'format' => null, 'source' => null],
            ['key' => 'nama_kabupaten', 'label' => 'Nama Kabupaten', 'order' => 12, 'format' => null, 'source' => null],
            ['key' => 'tax_type_name', 'label' => 'Jenis Pajak', 'order' => 13, 'format' => null, 'source' => null],
            ['key' => 'resp_pokok_pajak', 'label' => 'Pokok Pajak', 'order' => 14, 'format' => 'currency', 'source' => null],
            ['key' => 'resp_pokok_opsen', 'label' => 'Opsen Pajak', 'order' => 15, 'format' => 'currency', 'source' => null],
            ['key' => 'resp_jumlah_bayar', 'label' => 'Jumlah Bayar', 'order' => 16, 'format' => 'currency', 'source' => null],
            ['key' => 'jenis_pembayaran', 'label' => 'Jenis Pembayaran', 'order' => 17, 'format' => null, 'source' => null],
            ['key' => 'kode_transaksi', 'label' => 'Nomor Transaksi', 'order' => 18, 'format' => null, 'source' => null],
            ['key' => 'status', 'label' => 'Status', 'order' => 19, 'format' => null, 'source' => null],
        ];
    }

    public function baseQuery(): Builder
    {
        return EpajakTransaction::query()
            ->from('epajak_transaction as et')
            ->leftJoin('merchants as merchant', 'merchant.mid', '=', 'et.mid')
            ->leftJoin('reff_cabang as rc', 'rc.id', '=', 'merchant.cabang_id')
            ->leftJoin('users as u', 'u.username', '=', 'et.user_uid')
            ->leftJoin('reff_payment_type as rpt', 'rpt.payment_type_id', '=', 'et.payment_type_id')
            ->leftJoin('reff_transaction_status as rts', 'et.transaction_status_id', '=', 'rts.transaction_status_id')
            ->selectRaw("
                et.id as id,
                et.mid,
                et.transaction_time,
                COALESCE(rc.kode_cabang, '-') as kode_cabang,
                COALESCE(rc.name_cabang, '-') as name_cabang,
                COALESCE(merchant.name, '-') as merchant_nm,
                COALESCE(u.username, '-') as username,
                COALESCE(NULLIF(et.tid, ''), '-') as tid,
                COALESCE(et.bill_number, '-') as id_billing,
                COALESCE(json_extract(et.resp_inquiry_json, '$.Nomor'), '-') as nomor_sptpd,
                COALESCE(et.resp_kode_pajak, '-') as resp_kode_pajak,
                COALESCE(et.req_kode_daerah, '-') as kode_kabupaten,
                COALESCE(et.req_kode_daerah_nm, '-') as nama_kabupaten,
                COALESCE(et.tax_type_name, '-') as tax_type_name,
                COALESCE(et.resp_pokok_pajak, 0) as resp_pokok_pajak,
                COALESCE(et.resp_pokok_opsen, 0) as resp_pokok_opsen,
                COALESCE(et.resp_jumlah_bayar, 0) as resp_jumlah_bayar,
                COALESCE(rpt.payment_type_nm, '-') as jenis_pembayaran,
                COALESCE(et.no_resi, '-') as kode_transaksi,
                (CASE
                    WHEN et.transaction_status_id = 0 AND et.kalteng_sync_status = 0 THEN 'BERHASIL'
                    WHEN et.transaction_status_id = 0 THEN 'TERTUNDA'
                    ELSE COALESCE(rts.transaction_status_desc, '-')
                END) as status
            ")
            ->orderByDesc('et.transaction_time');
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
            ['key' => 'et.mid', 'label' => 'Merchant', 'type' => 'text'],
            ['key' => 'et.bill_number', 'label' => 'ID Billing', 'type' => 'text'],
            ['key' => 'et.req_kode_daerah', 'label' => 'Kabupaten', 'type' => 'text'],
            ['key' => 'et.payment_type_id', 'label' => 'Jenis Pembayaran', 'type' => 'text'],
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
