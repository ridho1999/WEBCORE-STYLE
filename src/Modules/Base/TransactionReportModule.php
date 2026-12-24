<?php

namespace CoreBank\Master\Modules\Base;

use CoreBank\Master\Modules\Base\Models\Transaction;
use CoreBank\Master\Modules\Contracts\ModuleContract;
use Illuminate\Database\Eloquent\Builder;

/**
 * Padanan dari LaporanTransactionReport di project lama — laporan read-only
 * atas ledger transaksi generik (lihat Transaction model). Kelas pertama dari
 * tier Report & Summary (grup "transaction"); lihat
 * docs/superpowers/plans/2026-12-24-ref-config-monitoring-report-status.md
 * untuk konteks kenapa tier ini sempat ditunda, dan status doc penerusnya
 * untuk investigasi yang membuka kembali tier ini.
 */
class TransactionReportModule implements ModuleContract
{
    public function key(): string
    {
        return 'laporan_transaction';
    }

    public function columns(): array
    {
        return [
            ['key' => 'transaction_time', 'label' => 'Waktu Transaksi', 'order' => 1, 'format' => 'datetime', 'source' => null],
            ['key' => 'transaction_status_id', 'label' => 'Status', 'order' => 2, 'format' => null, 'source' => null],
            ['key' => 'transaction_id', 'label' => 'ID Transaksi', 'order' => 3, 'format' => null, 'source' => null],
        ];
    }

    public function baseQuery(): Builder
    {
        return Transaction::query()->orderByDesc('transaction_time');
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
            ['key' => 'transaction_time', 'label' => 'Waktu Transaksi', 'type' => 'text'],
            ['key' => 'transaction_status_id', 'label' => 'Status', 'type' => 'text'],
            ['key' => 'transaction_id', 'label' => 'ID Transaksi', 'type' => 'text'],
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
