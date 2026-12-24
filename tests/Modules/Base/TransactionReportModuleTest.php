<?php

namespace CoreBank\Master\Tests\Modules\Base;

use CoreBank\Master\Modules\Base\Models\Transaction;
use CoreBank\Master\Modules\Base\TransactionReportModule;
use CoreBank\Master\Tests\TestCase;

class TransactionReportModuleTest extends TestCase
{
    public function test_declares_key_columns_and_slots(): void
    {
        $module = new TransactionReportModule();

        $this->assertSame('laporan_transaction', $module->key());
        $this->assertSame(
            ['transaction_time', 'transaction_status_id', 'transaction_id'],
            array_column($module->columns(), 'key'),
        );
        $this->assertSame(['header_actions', 'extra_columns', 'extra_filters'], array_keys($module->slots()));
    }

    public function test_base_query_targets_transaction_table(): void
    {
        $this->assertSame('transaction', (new TransactionReportModule())->baseQuery()->getModel()->getTable());
    }

    public function test_declares_no_write_actions_and_no_form_fields(): void
    {
        $module = new TransactionReportModule();

        $this->assertSame(
            ['create' => false, 'update' => false, 'delete' => false, 'export' => false, 'import' => false],
            $module->actions(),
        );
        $this->assertSame([], $module->formFields());
    }

    public function test_declares_filters(): void
    {
        $this->assertSame(
            ['transaction_time', 'transaction_status_id', 'transaction_id'],
            array_column((new TransactionReportModule())->filters(), 'key'),
        );
    }

    public function test_rows_are_ordered_newest_first(): void
    {
        Transaction::create([
            'transaction_id' => 'TRX-OLD',
            'transaction_time' => now()->subHour(),
            'transaction_status_id' => 0,
        ]);
        Transaction::create([
            'transaction_id' => 'TRX-NEW',
            'transaction_time' => now(),
            'transaction_status_id' => 0,
        ]);

        $ids = (new TransactionReportModule())->baseQuery()->pluck('transaction_id')->all();

        $this->assertSame(['TRX-NEW', 'TRX-OLD'], $ids);
    }
}
