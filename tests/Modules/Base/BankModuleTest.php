<?php

namespace CoreBank\Master\Tests\Modules\Base;

use CoreBank\Master\Modules\Base\BankModule;
use CoreBank\Master\Modules\Base\Models\ReffBank;
use CoreBank\Master\Tests\TestCase;

class BankModuleTest extends TestCase
{
    public function test_declares_key_columns_and_slots(): void
    {
        $module = new BankModule();

        $this->assertSame('bank', $module->key());
        $this->assertSame(['bank_code', 'bank_name', 'created_at'], array_column($module->columns(), 'key'));
        $this->assertSame(['header_actions', 'extra_columns', 'extra_filters'], array_keys($module->slots()));
    }

    public function test_base_query_targets_reff_bank_table(): void
    {
        $this->assertSame('reff_bank', (new BankModule())->baseQuery()->getModel()->getTable());
    }

    public function test_declares_standard_actions_but_not_export_import(): void
    {
        $actions = (new BankModule())->actions();

        $this->assertTrue($actions['create']);
        $this->assertTrue($actions['update']);
        $this->assertTrue($actions['delete']);
        $this->assertFalse($actions['export']);
        $this->assertFalse($actions['import']);
    }

    public function test_declares_form_fields_and_filters(): void
    {
        $module = new BankModule();

        $this->assertSame(['bank_code', 'bank_name'], array_column($module->formFields(), 'key'));
        $this->assertSame(['bank_name'], array_column($module->filters(), 'key'));
    }

    public function test_created_rows_are_returned_by_base_query(): void
    {
        ReffBank::create(['bank_code' => 'BCA', 'bank_name' => 'Bank BCA']);
        ReffBank::create(['bank_code' => 'BNI', 'bank_name' => 'Bank BNI']);

        $names = (new BankModule())->baseQuery()->orderBy('bank_code')->pluck('bank_name')->all();

        $this->assertSame(['Bank BCA', 'Bank BNI'], $names);
    }
}
