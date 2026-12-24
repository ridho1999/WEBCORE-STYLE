<?php

namespace CoreBank\Master\Tests\Modules\Base;

use CoreBank\Master\Modules\Base\Models\PaymentPlnTransaction;
use CoreBank\Master\Modules\Base\Models\PaymentUnivTransaction;
use CoreBank\Master\Modules\Base\Models\ProductGroup;
use CoreBank\Master\Modules\Base\Models\TaxTransaction;
use CoreBank\Master\Modules\Base\PaymentReportModule;
use CoreBank\Master\Tests\TestCase;
use Illuminate\Support\Facades\DB;

class PaymentReportModuleTest extends TestCase
{
    public function test_declares_key_columns_and_slots(): void
    {
        $module = new PaymentReportModule();

        $this->assertSame('laporan_payment', $module->key());
        $this->assertSame(['header_actions', 'extra_columns', 'extra_filters'], array_keys($module->slots()));
        $this->assertContains('merchant_nm', array_column($module->columns(), 'key'));
    }

    public function test_declares_no_write_actions_and_no_form_fields(): void
    {
        $module = new PaymentReportModule();

        $this->assertSame(
            ['create' => false, 'update' => false, 'delete' => false, 'export' => false, 'import' => false],
            $module->actions(),
        );
        $this->assertSame([], $module->formFields());
    }

    public function test_unions_all_three_biller_tables(): void
    {
        DB::table('merchants')->insert([
            'mid' => 'MID-1', 'name' => 'Toko A', 'status' => 'active',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        ProductGroup::create(['product_group_id' => 'PG-1', 'product_group_name' => 'PLN Prabayar']);

        PaymentPlnTransaction::create([
            'transaction_id' => 'PLN-1', 'transaction_time' => now(), 'mid' => 'MID-1',
            'product_group_id' => 'PG-1', 'amount' => 20000, 'transaction_status_id' => 0,
        ]);
        TaxTransaction::create([
            'transaction_id' => 'TAX-1', 'transaction_time' => now(), 'mid' => 'MID-1',
            'amount' => 50000, 'transaction_status_id' => 0,
        ]);
        PaymentUnivTransaction::create([
            'transaction_id' => 'UNIV-1', 'transaction_time' => now(), 'mid' => 'MID-1',
            'amount' => 150000, 'transaction_status_id' => 0,
        ]);

        $rows = (new PaymentReportModule())->baseQuery()->get();

        $this->assertCount(3, $rows);
        $transactionIds = $rows->pluck('transaction_id')->sort()->values()->all();
        $this->assertSame(['PLN-1', 'TAX-1', 'UNIV-1'], $transactionIds);

        $pln = $rows->firstWhere('transaction_id', 'PLN-1');
        $this->assertSame('Toko A', $pln->merchant_nm);
        $this->assertSame('PLN Prabayar', $pln->product_group_name);
    }

    public function test_rows_carry_a_synthetic_sequential_id_for_cursor_pagination(): void
    {
        PaymentPlnTransaction::create(['transaction_id' => 'PLN-1', 'transaction_time' => now(), 'amount' => 1, 'transaction_status_id' => 0]);
        TaxTransaction::create(['transaction_id' => 'TAX-1', 'transaction_time' => now(), 'amount' => 1, 'transaction_status_id' => 0]);

        $ids = (new PaymentReportModule())->baseQuery()->orderBy('id')->pluck('id')->all();

        $this->assertSame([1, 2], array_map('intval', $ids));
    }
}
