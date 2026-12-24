<?php

namespace CoreBank\Master\Tests\Modules\Base;

use CoreBank\Master\Modules\Base\FeeBasedModule;
use CoreBank\Master\Modules\Base\Models\FeeBased;
use CoreBank\Master\Tests\TestCase;

class FeeBasedModuleTest extends TestCase
{
    public function test_declares_key_columns_and_slots(): void
    {
        $module = new FeeBasedModule();

        $this->assertSame('feebased', $module->key());
        $this->assertSame(['name', 'percentage', 'created_at'], array_column($module->columns(), 'key'));
        $this->assertSame(['header_actions', 'extra_columns', 'extra_filters'], array_keys($module->slots()));
    }

    public function test_base_query_targets_reff_fee_based_table(): void
    {
        $this->assertSame('reff_fee_based', (new FeeBasedModule())->baseQuery()->getModel()->getTable());
    }

    public function test_declares_standard_actions_but_not_export_import(): void
    {
        $actions = (new FeeBasedModule())->actions();

        $this->assertTrue($actions['create']);
        $this->assertTrue($actions['update']);
        $this->assertTrue($actions['delete']);
        $this->assertFalse($actions['export']);
        $this->assertFalse($actions['import']);
    }

    public function test_declares_form_fields_and_filters(): void
    {
        $module = new FeeBasedModule();

        $this->assertSame(['name', 'percentage'], array_column($module->formFields(), 'key'));
        $this->assertSame(['name'], array_column($module->filters(), 'key'));
    }

    public function test_created_rows_are_returned_by_base_query(): void
    {
        FeeBased::create(['name' => 'Listrik', 'percentage' => 1.0]);
        FeeBased::create(['name' => 'Air', 'percentage' => 0.5]);

        $names = (new FeeBasedModule())->baseQuery()->orderBy('id')->pluck('name')->all();

        $this->assertSame(['Listrik', 'Air'], $names);
    }
}
