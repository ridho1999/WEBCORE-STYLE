<?php

namespace CoreBank\Master\Modules\Base;

use CoreBank\Master\Modules\Base\Models\PaymentPlnTransaction;
use CoreBank\Master\Modules\Base\Models\PaymentUnivTransaction;
use CoreBank\Master\Modules\Base\Models\TaxTransaction;
use CoreBank\Master\Modules\Contracts\ModuleContract;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Padanan dari LaporanPaymentReport di project lama — gabungan (UNION) tiga
 * tabel biller: payment_pln_transaction, tax_transaction,
 * payment_univ_transaction (bentuknya identik, lihat ketiga model terkait).
 *
 * Project lama membangun UNION ini lewat DB::raw mentah ber-dialek Postgres
 * (COALESCE dengan double-quote alias, LIKE pola BIN kartu untuk menentukan
 * "tipe_bayar" kredit/on-us/off-us). Di sini di-port pakai union()/unionAll()
 * Eloquent yang portable (jalan di SQLite test maupun Postgres produksi),
 * dan logika tipe_bayar (klasifikasi BIN kartu) sengaja TIDAK diporting —
 * businesslogic itu bergantung pada nilai `bin_kredit_kkpd` di config_map
 * yang spesifik per bank dan tidak terverifikasi strukturnya; card_no tetap
 * diekspos mentah supaya keputusan klasifikasi bisa dibuat di lapisan lain
 * jika dibutuhkan nanti.
 *
 * Sama seperti RekapTrxReportModule/LakupandaiSummaryModule: UNION + id
 * sintetis ROW_NUMBER() OVER (...) supaya CursorPaginator (yang selalu
 * mengurutkan/memfilter lewat kolom `id`) tetap valid.
 */
class PaymentReportModule implements ModuleContract
{
    public function key(): string
    {
        return 'laporan_payment';
    }

    public function columns(): array
    {
        return [
            ['key' => 'transaction_time', 'label' => 'Waktu Pembayaran', 'order' => 1, 'format' => 'datetime', 'source' => null],
            ['key' => 'kode_cabang', 'label' => 'Kode Cabang', 'order' => 2, 'format' => null, 'source' => null],
            ['key' => 'merchant_nm', 'label' => 'Nama Merchant', 'order' => 3, 'format' => null, 'source' => null],
            ['key' => 'amount', 'label' => 'Jumlah', 'order' => 4, 'format' => 'currency', 'source' => null],
            ['key' => 'fee', 'label' => 'Biaya Admin', 'order' => 5, 'format' => 'currency', 'source' => null],
            ['key' => 'account_number', 'label' => 'Nomor Akun', 'order' => 6, 'format' => null, 'source' => null],
            ['key' => 'product_group_name', 'label' => 'Nama Grup Produk', 'order' => 7, 'format' => null, 'source' => null],
            ['key' => 'no_resi', 'label' => 'No Resi', 'order' => 8, 'format' => null, 'source' => null],
            ['key' => 'tid', 'label' => 'Terminal ID', 'order' => 9, 'format' => null, 'source' => null],
            ['key' => 'transaction_status_id', 'label' => 'Status', 'order' => 10, 'format' => null, 'source' => null],
        ];
    }

    public function baseQuery(): Builder
    {
        $columns = [
            'transaction_id', 'device_id', 'transaction_time', 'user_uid',
            'rc_biller', 'rc_sw', 'transaction_status_id', 'product_group_id',
            'service_id', 'mid', 'amount', 'fee', 'account_number', 'no_resi',
            'tid', 'berita', 'card_no',
        ];

        $union = PaymentPlnTransaction::query()->select($columns)
            ->union(TaxTransaction::query()->select($columns))
            ->union(PaymentUnivTransaction::query()->select($columns));

        $sub = DB::query()
            ->fromSub($union, 'pt')
            ->leftJoin('merchants as merchant', 'merchant.mid', '=', 'pt.mid')
            ->leftJoin('reff_cabang as rc', 'rc.id', '=', 'merchant.cabang_id')
            ->leftJoin('product_group as pg', 'pg.product_group_id', '=', 'pt.product_group_id')
            ->selectRaw("
                ROW_NUMBER() OVER (ORDER BY rc.kode_cabang, pt.transaction_time DESC) as id,
                pt.transaction_id,
                pt.transaction_time,
                pt.mid,
                COALESCE(rc.kode_cabang, '-') as kode_cabang,
                COALESCE(merchant.name, '-') as merchant_nm,
                COALESCE(NULLIF(pt.amount, 0), 0) as amount,
                COALESCE(NULLIF(pt.fee, 0), 0) as fee,
                COALESCE(pt.account_number, '-') as account_number,
                COALESCE(pg.product_group_name, '-') as product_group_name,
                COALESCE(pt.no_resi, '-') as no_resi,
                COALESCE(NULLIF(pt.tid, ''), '-') as tid,
                pt.transaction_status_id
            ");

        return PaymentPlnTransaction::query()->fromSub($sub, 'payment_report');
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
            ['key' => 'transaction_time', 'label' => 'Waktu Transaksi', 'type' => 'text'],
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
