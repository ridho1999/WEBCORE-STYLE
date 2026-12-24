<?php

namespace CoreBank\Master\Modules\Base;

use CoreBank\Master\Modules\Base\Models\TaxTransaction;
use CoreBank\Master\Modules\Contracts\ModuleContract;
use Illuminate\Database\Eloquent\Builder;

/**
 * Padanan dari LaporanSamsatReport di project lama — detail transaksi
 * pembayaran pajak kendaraan (PKB/SWDKLLJ/opsen) lewat tax_transaction.
 *
 * Project lama me-resolve cara membaca "jenis pembayaran" secara dinamis
 * lewat App\Support\SamsatPaymentType::resolve() -- schema introspection
 * runtime yang mendukung tiga bentuk tax_transaction berbeda tergantung
 * tenant (kolom payment_type_nm langsung, samsat_payment_type, atau
 * payment_type_id + join reff_payment_type). Ini murni mekanisme
 * kompatibilitas multi-tenant untuk deployment yang berbeda-beda, bukan
 * business logic laporan itu sendiri -- karena tier ini membangun SATU
 * schema kanonik (bukan per-tenant), saya pilih satu bentuk paling
 * konsisten dengan modul lain: payment_type_id + join reff_payment_type.
 *
 * status: sama persis dengan EpajakReportModule (grup 7) -- BERHASIL jika
 * transaction_status_id=0 dan kalteng_sync_status=0, TERTUNDA jika
 * transaction_status_id=0 tapi belum sinkron, selain itu fallback ke
 * reff_transaction_status.transaction_status_desc.
 *
 * Filter 'status' di legacy punya sentinel value khusus ('99' berarti
 * "kalteng_sync_status != 0", nilai lain berarti "= nilai itu") yang tidak
 * bisa direpresentasikan lewat TextFilterApplier generik di tier ini
 * (hanya equality/like) -- tidak diporting, filter kalteng_sync_status
 * diekspos sebagai filter equality polos saja.
 *
 * Per baris (bukan agregat): `tax_transaction.id` langsung dipakai sebagai
 * id CursorPaginator.
 */
class SamsatReportModule implements ModuleContract
{
    public function key(): string
    {
        return 'laporan_samsat';
    }

    public function columns(): array
    {
        return [
            ['key' => 'transaction_time', 'label' => 'Waktu Transaksi', 'order' => 1, 'format' => 'datetime', 'source' => null],
            ['key' => 'kode_cabang', 'label' => 'Kode Cabang', 'order' => 2, 'format' => null, 'source' => null],
            ['key' => 'name_cabang', 'label' => 'Nama Cabang', 'order' => 3, 'format' => null, 'source' => null],
            ['key' => 'merchant_nm', 'label' => 'Nama Merchant', 'order' => 4, 'format' => null, 'source' => null],
            ['key' => 'tid', 'label' => 'TID', 'order' => 5, 'format' => null, 'source' => null],
            ['key' => 'mid', 'label' => 'MID', 'order' => 6, 'format' => null, 'source' => null],
            ['key' => 'payment_type_nm', 'label' => 'Jenis Pembayaran', 'order' => 7, 'format' => null, 'source' => null],
            ['key' => 'bill_number', 'label' => 'Kode Billing', 'order' => 8, 'format' => null, 'source' => null],
            ['key' => 'subdistrict_id', 'label' => 'Kode Daerah', 'order' => 9, 'format' => null, 'source' => null],
            ['key' => 'samsat_no_bpkb', 'label' => 'No BPKB', 'order' => 10, 'format' => null, 'source' => null],
            ['key' => 'samsat_nama_wp', 'label' => 'Nama Wajib Pajak', 'order' => 11, 'format' => null, 'source' => null],
            ['key' => 'samsat_milik_ke', 'label' => 'Milik Ke', 'order' => 12, 'format' => null, 'source' => null],
            ['key' => 'samsat_pokok_pkb', 'label' => 'Pokok PKB', 'order' => 13, 'format' => 'currency', 'source' => null],
            ['key' => 'samsat_denda_pkb', 'label' => 'Denda PKB', 'order' => 14, 'format' => 'currency', 'source' => null],
            ['key' => 'samsat_tunggakan_pkb', 'label' => 'Tunggakan PKB', 'order' => 15, 'format' => 'currency', 'source' => null],
            ['key' => 'samsat_tunggakan_denda_pkb', 'label' => 'Tunggakan Denda PKB', 'order' => 16, 'format' => 'currency', 'source' => null],
            ['key' => 'samsat_pokok_swdkljj', 'label' => 'Pokok SWDKLLJ', 'order' => 17, 'format' => 'currency', 'source' => null],
            ['key' => 'samsat_denda_swdkljj', 'label' => 'Denda SWDKLLJ', 'order' => 18, 'format' => 'currency', 'source' => null],
            ['key' => 'samsat_tunggakan_swdkljj', 'label' => 'Tunggakan SWDKLLJ', 'order' => 19, 'format' => 'currency', 'source' => null],
            ['key' => 'samsat_tunggakan_denda_swdkljj', 'label' => 'Tunggakan Denda SWDKLLJ', 'order' => 20, 'format' => 'currency', 'source' => null],
            ['key' => 'samsat_opsen_pokok_pkb', 'label' => 'Opsen Pokok PKB', 'order' => 21, 'format' => 'currency', 'source' => null],
            ['key' => 'samsat_denda_opsen_pkb', 'label' => 'Denda Opsen PKB', 'order' => 22, 'format' => 'currency', 'source' => null],
            ['key' => 'samsat_tunggakan_opsen_pkb', 'label' => 'Tunggakan Opsen PKB', 'order' => 23, 'format' => 'currency', 'source' => null],
            ['key' => 'samsat_denda_tunggakan_opsen_pkb', 'label' => 'Denda Tunggakan Opsen PKB', 'order' => 24, 'format' => 'currency', 'source' => null],
            ['key' => 'samsat_bbpnkb', 'label' => 'BBNKB', 'order' => 25, 'format' => 'currency', 'source' => null],
            ['key' => 'samsat_pokok_sp3', 'label' => 'Pokok SP3', 'order' => 26, 'format' => 'currency', 'source' => null],
            ['key' => 'samsat_jml_denda', 'label' => 'Jumlah Denda', 'order' => 27, 'format' => 'currency', 'source' => null],
            ['key' => 'samsat_jml_bayar', 'label' => 'Jumlah Bayar', 'order' => 28, 'format' => 'currency', 'source' => null],
            ['key' => 'no_resi', 'label' => 'No Referensi', 'order' => 29, 'format' => null, 'source' => null],
            ['key' => 'status', 'label' => 'Status', 'order' => 30, 'format' => null, 'source' => null],
        ];
    }

    public function baseQuery(): Builder
    {
        return TaxTransaction::query()
            ->from('tax_transaction')
            ->leftJoin('merchants as merchant', 'merchant.mid', '=', 'tax_transaction.mid')
            ->leftJoin('reff_cabang as rc', 'rc.id', '=', 'merchant.cabang_id')
            ->leftJoin('reff_transaction_status as rts', 'rts.transaction_status_id', '=', 'tax_transaction.transaction_status_id')
            ->leftJoin('reff_payment_type as rpt', 'rpt.payment_type_id', '=', 'tax_transaction.payment_type_id')
            ->selectRaw("
                tax_transaction.id as id,
                tax_transaction.transaction_time,
                COALESCE(rc.kode_cabang, '-') as kode_cabang,
                COALESCE(rc.name_cabang, '-') as name_cabang,
                COALESCE(merchant.name, '-') as merchant_nm,
                COALESCE(NULLIF(tax_transaction.tid, ''), '-') as tid,
                tax_transaction.mid,
                COALESCE(rpt.payment_type_nm, '-') as payment_type_nm,
                tax_transaction.bill_number,
                tax_transaction.subdistrict_id,
                tax_transaction.samsat_no_bpkb,
                tax_transaction.samsat_nama_wp,
                tax_transaction.samsat_milik_ke,
                tax_transaction.samsat_pokok_pkb,
                tax_transaction.samsat_denda_pkb,
                tax_transaction.samsat_tunggakan_pkb,
                tax_transaction.samsat_tunggakan_denda_pkb,
                tax_transaction.samsat_pokok_swdkljj,
                tax_transaction.samsat_denda_swdkljj,
                tax_transaction.samsat_tunggakan_swdkljj,
                tax_transaction.samsat_tunggakan_denda_swdkljj,
                tax_transaction.samsat_opsen_pokok_pkb,
                tax_transaction.samsat_denda_opsen_pkb,
                tax_transaction.samsat_tunggakan_opsen_pkb,
                tax_transaction.samsat_denda_tunggakan_opsen_pkb,
                tax_transaction.samsat_bbpnkb,
                tax_transaction.samsat_pokok_sp3,
                tax_transaction.samsat_jml_denda,
                tax_transaction.samsat_jml_bayar,
                tax_transaction.no_resi,
                (CASE
                    WHEN tax_transaction.transaction_status_id = 0 THEN
                        (CASE WHEN tax_transaction.kalteng_sync_status = 0 THEN 'BERHASIL' ELSE 'TERTUNDA' END)
                    ELSE rts.transaction_status_desc
                END) as status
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
            ['key' => 'tax_transaction.mid', 'label' => 'Merchant', 'type' => 'text'],
            ['key' => 'tax_transaction.payment_type_id', 'label' => 'Jenis Pembayaran', 'type' => 'text'],
            ['key' => 'tax_transaction.bill_number', 'label' => 'Kode Billing', 'type' => 'text'],
            ['key' => 'tax_transaction.no_resi', 'label' => 'No Referensi', 'type' => 'text'],
            ['key' => 'tax_transaction.kalteng_sync_status', 'label' => 'Status Sinkron', 'type' => 'text'],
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
