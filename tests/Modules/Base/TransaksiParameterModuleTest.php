<?php

namespace CoreBank\Master\Tests\Modules\Base;

use CoreBank\Master\Modules\Base\Models\TransaksiParameter;
use CoreBank\Master\Modules\Base\TransaksiParameterModule;
use CoreBank\Master\Tests\TestCase;

class TransaksiParameterModuleTest extends TestCase
{
    public function test_declares_key_columns_and_slots(): void
    {
        $module = new TransaksiParameterModule();

        $this->assertSame('transaksi_parameter', $module->key());
        $this->assertSame(['name_parameter', 'fee_parameter', 'created_at'], array_column($module->columns(), 'key'));
        $this->assertSame(['header_actions', 'extra_columns', 'extra_filters'], array_keys($module->slots()));
    }

    public function test_base_query_targets_reff_transaksi_parameter_table(): void
    {
        $this->assertSame('reff_transaksi_parameter', (new TransaksiParameterModule())->baseQuery()->getModel()->getTable());
    }

    public function test_declares_standard_actions_but_not_export_import(): void
    {
        $actions = (new TransaksiParameterModule())->actions();

        $this->assertTrue($actions['create']);
        $this->assertTrue($actions['update']);
        $this->assertTrue($actions['delete']);
        $this->assertFalse($actions['export']);
        $this->assertFalse($actions['import']);
    }

    public function test_declares_form_fields_and_filters(): void
    {
        $module = new TransaksiParameterModule();

        $this->assertSame(['name_parameter', 'fee_parameter'], array_column($module->formFields(), 'key'));
        $this->assertSame(['name_parameter'], array_column($module->filters(), 'key'));
    }

    public function test_created_rows_are_returned_by_base_query(): void
    {
        TransaksiParameter::create(['name_parameter' => 'Transfer', 'fee_parameter' => 2500]);
        TransaksiParameter::create(['name_parameter' => 'Tarik Tunai', 'fee_parameter' => 5000]);

        $names = (new TransaksiParameterModule())->baseQuery()->orderBy('id')->pluck('name_parameter')->all();

        $this->assertSame(['Transfer', 'Tarik Tunai'], $names);
    }
}
