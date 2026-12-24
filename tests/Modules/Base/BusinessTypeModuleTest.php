<?php

namespace CoreBank\Master\Tests\Modules\Base;

use CoreBank\Master\Modules\Base\BusinessTypeModule;
use CoreBank\Master\Modules\Base\Models\BusinessType;
use CoreBank\Master\Tests\TestCase;

class BusinessTypeModuleTest extends TestCase
{
    public function test_declares_key_columns_and_slots(): void
    {
        $module = new BusinessTypeModule();

        $this->assertSame('business_type', $module->key());
        $this->assertSame(['name', 'percentage', 'created_at'], array_column($module->columns(), 'key'));
        $this->assertSame(['header_actions', 'extra_columns', 'extra_filters'], array_keys($module->slots()));
    }

    public function test_base_query_targets_reff_business_type_table(): void
    {
        $this->assertSame('reff_business_type', (new BusinessTypeModule())->baseQuery()->getModel()->getTable());
    }

    public function test_declares_standard_actions_but_not_export_import(): void
    {
        $actions = (new BusinessTypeModule())->actions();

        $this->assertTrue($actions['create']);
        $this->assertTrue($actions['update']);
        $this->assertTrue($actions['delete']);
        $this->assertFalse($actions['export']);
        $this->assertFalse($actions['import']);
    }

    public function test_declares_form_fields_and_filters(): void
    {
        $module = new BusinessTypeModule();

        $this->assertSame(['name', 'percentage'], array_column($module->formFields(), 'key'));
        $this->assertSame(['name'], array_column($module->filters(), 'key'));
    }

    public function test_created_rows_are_returned_by_base_query(): void
    {
        BusinessType::create(['name' => 'Retail', 'percentage' => 1.5]);
        BusinessType::create(['name' => 'F&B', 'percentage' => 2.0]);

        $names = (new BusinessTypeModule())->baseQuery()->orderBy('id')->pluck('name')->all();

        $this->assertSame(['Retail', 'F&B'], $names);
    }
}
