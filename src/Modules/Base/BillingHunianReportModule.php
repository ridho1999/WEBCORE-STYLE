<?php

namespace CoreBank\Master\Modules\Base;

use CoreBank\Master\Modules\Base\Models\HunianTransaksi;
use CoreBank\Master\Modules\Contracts\ModuleContract;
use Illuminate\Database\Eloquent\Builder;

/**
 * Padanan dari LaporanBillingHunianReport di project lama — detail
 * transaksi billing hunian/rusun.
 *
 * Berbeda dari kebanyakan grup lain di tier ini: hunian_transaksi sudah
 * jadi tabel laporan yang didenormalisasi sendiri (branch_code, rusun_name,
 * petugas_name, dst langsung di baris transaksi), jadi query ini tidak
 * perlu join ke merchant/reff_* untuk menampilkan field. Join ke `merchant`
 * di project lama (BaseLaporanBillingHunianReport::baseQuery()) dikonfirmasi
 * dari membaca scopeMerchant()/AdminScope::apply() hanya dipakai untuk
 * otorisasi baris (merchant-admin hanya melihat merchant miliknya sendiri),
 * bukan untuk menampilkan field apa pun — tidak diporting, konsisten dengan
 * prinsip "drop presentation/access-control joins" di tier ini.
 *
 * payment_method ('CASH'/'DEBIT'/'QRIS'), transaction_category
 * ('TUNAI'/lainnya), dan status ('SUCCESS'/'PENDING'/'FAILED') di project
 * lama diterjemahkan lewat array PHP statis (bukan tabel referensi), tapi
 * karena ketiganya ada di kontrak columns() yang live, terjemahannya
 * diporting sebagai CASE SQL — mengikuti "port business meaning" sama
 * seperti modul lain di tier ini yang menerjemahkan lewat join reff_*.
 * Badge HTML dan dash-substitution (e($x ?: '-')) di formatRow() legacy
 * murni presentasi, tidak diporting.
 *
 * Per baris (bukan agregat): `h.id` langsung dipakai sebagai id
 * CursorPaginator.
 */
class BillingHunianReportModule implements ModuleContract
{
    public function key(): string
    {
        return 'laporan_billing_hunian';
    }

    public function columns(): array
    {
        return [
            ['key' => 'transaction_at', 'label' => 'Waktu Transaksi', 'order' => 1, 'format' => 'datetime', 'source' => null],
            ['key' => 'branch_code', 'label' => 'Kode Cabang', 'order' => 2, 'format' => null, 'source' => null],
            ['key' => 'rusun_name', 'label' => 'Nama Merchant', 'order' => 3, 'format' => null, 'source' => null],
            ['key' => 'tid', 'label' => 'Terminal ID', 'order' => 4, 'format' => null, 'source' => null],
            ['key' => 'tid_qris', 'label' => 'TID QRIS', 'order' => 5, 'format' => null, 'source' => null],
            ['key' => 'terminal_brand', 'label' => 'Brand', 'order' => 6, 'format' => null, 'source' => null],
            ['key' => 'payment_method', 'label' => 'Jenis Transaksi', 'order' => 7, 'format' => null, 'source' => null],
            ['key' => 'transaction_category', 'label' => 'Tipe Transaksi', 'order' => 8, 'format' => null, 'source' => null],
            ['key' => 'amount_tagihan_baru', 'label' => 'Tagihan Baru', 'order' => 9, 'format' => 'currency', 'source' => null],
            ['key' => 'total_amount', 'label' => 'Jumlah', 'order' => 10, 'format' => 'currency', 'source' => null],
            ['key' => 'petugas_name', 'label' => 'Petugas', 'order' => 11, 'format' => null, 'source' => null],
            ['key' => 'penghuni_name', 'label' => 'Nama Penghuni', 'order' => 12, 'format' => null, 'source' => null],
            ['key' => 'unit_no', 'label' => 'No. Unit', 'order' => 13, 'format' => null, 'source' => null],
            ['key' => 'reference_no', 'label' => 'No. Resi', 'order' => 14, 'format' => null, 'source' => null],
            ['key' => 'catatan', 'label' => 'Catatan', 'order' => 15, 'format' => null, 'source' => null],
            ['key' => 'status', 'label' => 'Status', 'order' => 16, 'format' => null, 'source' => null],
        ];
    }

    public function baseQuery(): Builder
    {
        return HunianTransaksi::query()
            ->from('hunian_transaksi as h')
            ->selectRaw("
                h.id as id,
                h.transaction_at,
                h.branch_code,
                h.rusun_name,
                h.tid,
                h.tid_qris,
                h.terminal_brand,
                (CASE h.payment_method
                    WHEN 'CASH' THEN 'Tunai'
                    WHEN 'DEBIT' THEN 'Debit'
                    WHEN 'QRIS' THEN 'QRIS'
                    ELSE h.payment_method
                END) as payment_method,
                (CASE WHEN h.transaction_category = 'TUNAI' THEN 'Tunai' ELSE 'Non Tunai' END) as transaction_category,
                h.amount_tagihan_baru,
                h.total_amount,
                h.petugas_name,
                h.penghuni_name,
                h.unit_no,
                h.reference_no,
                h.catatan,
                (CASE h.status
                    WHEN 'SUCCESS' THEN 'Berhasil'
                    WHEN 'PENDING' THEN 'Menunggu'
                    WHEN 'FAILED' THEN 'Gagal'
                    ELSE h.status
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
            ['key' => 'h.merchant_id', 'label' => 'Merchant', 'type' => 'text'],
            ['key' => 'h.kabupaten_code', 'label' => 'Kabupaten', 'type' => 'text'],
            ['key' => 'h.petugas_id', 'label' => 'Petugas', 'type' => 'text'],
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
