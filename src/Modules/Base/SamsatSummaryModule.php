<?php

namespace CoreBank\Master\Modules\Base;

use CoreBank\Master\Modules\Base\Models\TaxTransaction;
use CoreBank\Master\Modules\Contracts\ModuleContract;
use Illuminate\Database\Eloquent\Builder;

/**
 * Padanan dari SummarySamsatSummary di project lama — rekap jumlah
 * transaksi, total denda/bayar, dan persentase breakdown status
 * (berhasil/pending/gagal/waiting/reversal_success) per cabang/merchant.
 *
 * Sumber MASTER-nya bersih (tidak ada TODO-stub, semua yang dihitung
 * query memang diekspos lewat columns()). Breakdown status pakai kode
 * transaction_status_id mentah (1=gagal, 4=waiting/menunggu pembayaran,
 * 10=reversal sukses) -- konstanta legacy yang tidak terdokumentasi,
 * dipertahankan apa adanya seperti konvensi di tier ini untuk konstanta
 * semacam ini. Formula persentase legacy yang diobfuscate
 * (`ROUND(COUNT(...) * 0.1 * 1000 / COUNT(...), 2)`) disederhanakan jadi
 * `100.0 * COUNT(...) / COUNT(...)` yang secara matematis identik,
 * konsisten dengan modul Summary lain di tier ini.
 *
 * Laporan agregat (GROUP BY per cabang/merchant) -- id sintetis
 * ROW_NUMBER() OVER (...) + fromSub().
 */
class SamsatSummaryModule implements ModuleContract
{
    public function key(): string
    {
        return 'summary_samsat';
    }

    public function columns(): array
    {
        return [
            ['key' => 'kode_cabang', 'label' => 'Kode Cabang', 'order' => 1, 'format' => null, 'source' => null],
            ['key' => 'name_cabang', 'label' => 'Nama Cabang', 'order' => 2, 'format' => null, 'source' => null],
            ['key' => 'merchant_nm', 'label' => 'Nama Merchant', 'order' => 3, 'format' => null, 'source' => null],
            ['key' => 'jumlah_transaksi', 'label' => 'Jumlah Transaksi', 'order' => 4, 'format' => null, 'source' => null],
            ['key' => 'samsat_jml_denda', 'label' => 'Jumlah Denda', 'order' => 5, 'format' => 'currency', 'source' => null],
            ['key' => 'samsat_jml_bayar', 'label' => 'Jumlah Bayar', 'order' => 6, 'format' => 'currency', 'source' => null],
            ['key' => 'transaksi_berhasil', 'label' => 'Transaksi Berhasil(%)', 'order' => 7, 'format' => 'percent', 'source' => null],
            ['key' => 'transaksi_pending', 'label' => 'Transaksi Tertunda(%)', 'order' => 8, 'format' => 'percent', 'source' => null],
            ['key' => 'transaksi_waiting', 'label' => 'Transaksi Menunggu Pembayaran(%)', 'order' => 9, 'format' => 'percent', 'source' => null],
            ['key' => 'transaksi_gagal', 'label' => 'Transaksi Gagal(%)', 'order' => 10, 'format' => 'percent', 'source' => null],
            ['key' => 'transaksi_reversal_success', 'label' => 'Transaksi Reversal Sukses(%)', 'order' => 11, 'format' => 'percent', 'source' => null],
        ];
    }

    public function baseQuery(): Builder
    {
        $sub = TaxTransaction::query()
            ->from('tax_transaction')
            ->leftJoin('merchants as merchant', 'merchant.mid', '=', 'tax_transaction.mid')
            ->leftJoin('reff_cabang as rc', 'rc.id', '=', 'merchant.cabang_id')
            ->selectRaw("
                ROW_NUMBER() OVER (ORDER BY rc.kode_cabang, tax_transaction.mid) as id,
                COALESCE(rc.kode_cabang, '-') as kode_cabang,
                COALESCE(rc.name_cabang, '-') as name_cabang,
                COALESCE(merchant.name, '-') as merchant_nm,
                tax_transaction.mid,
                COUNT(tax_transaction.transaction_id) as jumlah_transaksi,
                SUM(tax_transaction.samsat_jml_denda) as samsat_jml_denda,
                SUM(tax_transaction.samsat_jml_bayar) as samsat_jml_bayar,
                (100.0 * COUNT(CASE WHEN tax_transaction.kalteng_sync_status = 0 AND tax_transaction.transaction_status_id = 0 THEN 1 ELSE NULL END) / COUNT(tax_transaction.transaction_id)) as transaksi_berhasil,
                (100.0 * COUNT(CASE WHEN tax_transaction.kalteng_sync_status != 0 AND tax_transaction.transaction_status_id = 0 THEN 1 ELSE NULL END) / COUNT(tax_transaction.transaction_id)) as transaksi_pending,
                (100.0 * COUNT(CASE WHEN tax_transaction.transaction_status_id = 1 THEN 1 ELSE NULL END) / COUNT(tax_transaction.transaction_id)) as transaksi_gagal,
                (100.0 * COUNT(CASE WHEN tax_transaction.transaction_status_id = 4 THEN 1 ELSE NULL END) / COUNT(tax_transaction.transaction_id)) as transaksi_waiting,
                (100.0 * COUNT(CASE WHEN tax_transaction.transaction_status_id = 10 THEN 1 ELSE NULL END) / COUNT(tax_transaction.transaction_id)) as transaksi_reversal_success
            ")
            ->groupBy('rc.kode_cabang', 'rc.name_cabang', 'merchant.name', 'tax_transaction.mid');

        return TaxTransaction::query()->fromSub($sub, 'samsat_summary');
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
        return [];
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
