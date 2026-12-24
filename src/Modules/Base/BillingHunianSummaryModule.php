<?php

namespace CoreBank\Master\Modules\Base;

use CoreBank\Master\Modules\Base\Models\HunianTransaksi;
use CoreBank\Master\Modules\Contracts\ModuleContract;
use Illuminate\Database\Eloquent\Builder;

/**
 * Padanan dari SummaryBillingHunianSummary di project lama — rekap
 * persentase sukses/gagal transaksi billing hunian per terminal/petugas.
 *
 * Sumber MASTER-nya bersih (tidak ada TODO-stub atau breakdown computed
 * yang tidak dipakai). Transaksi dengan status selain SUCCESS/FAILED
 * (yaitu PENDING) dikeluarkan dari agregasi sama sekali, bukan cuma dari
 * pembilang -- diporting persis lewat whereIn, karena ini mengubah hasil
 * agregasi, bukan presentasi.
 *
 * "Nama Merchant" di titleColumns() legacy sengaja dipetakan ke key
 * `rusun_name` (bukan nama merchant sesungguhnya) -- dipertahankan apa
 * adanya mengikuti pasangan label/key asli.
 *
 * Laporan agregat (GROUP BY per cabang/merchant/terminal/petugas) -- id
 * sintetis ROW_NUMBER() OVER (...) + fromSub().
 */
class BillingHunianSummaryModule implements ModuleContract
{
    public function key(): string
    {
        return 'summary_billing_hunian';
    }

    public function columns(): array
    {
        return [
            ['key' => 'branch_code', 'label' => 'Kode Cabang', 'order' => 1, 'format' => null, 'source' => null],
            ['key' => 'branch_name', 'label' => 'Nama Cabang', 'order' => 2, 'format' => null, 'source' => null],
            ['key' => 'merchant_id', 'label' => 'Merchant ID', 'order' => 3, 'format' => null, 'source' => null],
            ['key' => 'rusun_name', 'label' => 'Nama Merchant', 'order' => 4, 'format' => null, 'source' => null],
            ['key' => 'tid', 'label' => 'Terminal ID', 'order' => 5, 'format' => null, 'source' => null],
            ['key' => 'tid_qris', 'label' => 'TID QRIS', 'order' => 6, 'format' => null, 'source' => null],
            ['key' => 'terminal_brand', 'label' => 'Brand', 'order' => 7, 'format' => null, 'source' => null],
            ['key' => 'petugas_name', 'label' => 'Petugas', 'order' => 8, 'format' => null, 'source' => null],
            ['key' => 'transaksi_berhasil', 'label' => 'Transaksi Berhasil', 'order' => 9, 'format' => 'percent', 'source' => null],
            ['key' => 'transaksi_gagal', 'label' => 'Transaksi Gagal', 'order' => 10, 'format' => 'percent', 'source' => null],
        ];
    }

    public function baseQuery(): Builder
    {
        $sub = HunianTransaksi::query()
            ->from('hunian_transaksi as h')
            ->whereIn('h.status', ['SUCCESS', 'FAILED'])
            ->selectRaw("
                ROW_NUMBER() OVER (ORDER BY h.branch_code, h.rusun_name, h.tid, h.petugas_name) as id,
                h.branch_code,
                h.branch_name,
                h.merchant_id,
                h.rusun_name,
                h.tid,
                h.tid_qris,
                h.terminal_brand,
                h.petugas_name,
                (100.0 * SUM(CASE WHEN h.status = 'SUCCESS' THEN 1 ELSE 0 END) / COUNT(*)) as transaksi_berhasil,
                (100.0 * SUM(CASE WHEN h.status = 'FAILED' THEN 1 ELSE 0 END) / COUNT(*)) as transaksi_gagal
            ")
            ->groupBy('h.branch_code', 'h.branch_name', 'h.merchant_id', 'h.rusun_name', 'h.tid', 'h.tid_qris', 'h.terminal_brand', 'h.petugas_id', 'h.petugas_name');

        return HunianTransaksi::query()->fromSub($sub, 'billing_hunian_summary');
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
