<?php

namespace CoreBank\Master\Tests\Modules\Base;

use CoreBank\Master\Modules\Base\Models\RewardTax;
use CoreBank\Master\Modules\Base\RewardTaxModule;
use CoreBank\Master\Tests\TestCase;

class RewardTaxModuleTest extends TestCase
{
    public function test_declares_key_columns_and_slots(): void
    {
        $module = new RewardTaxModule();

        $this->assertSame('reward_tax', $module->key());
        $this->assertSame(['name', 'percentage', 'created_at'], array_column($module->columns(), 'key'));
        $this->assertSame(['header_actions', 'extra_columns', 'extra_filters'], array_keys($module->slots()));
    }

    public function test_base_query_targets_reff_reward_tax_table(): void
    {
        $this->assertSame('reff_reward_tax', (new RewardTaxModule())->baseQuery()->getModel()->getTable());
    }

    public function test_declares_standard_actions_but_not_export_import(): void
    {
        $actions = (new RewardTaxModule())->actions();

        $this->assertTrue($actions['create']);
        $this->assertTrue($actions['update']);
        $this->assertTrue($actions['delete']);
        $this->assertFalse($actions['export']);
        $this->assertFalse($actions['import']);
    }

    public function test_declares_form_fields_and_filters(): void
    {
        $module = new RewardTaxModule();

        $this->assertSame(['name', 'percentage'], array_column($module->formFields(), 'key'));
        $this->assertSame(['name'], array_column($module->filters(), 'key'));
    }

    public function test_created_rows_are_returned_by_base_query(): void
    {
        RewardTax::create(['name' => 'PPh 21', 'percentage' => 5.0]);
        RewardTax::create(['name' => 'PPh 23', 'percentage' => 2.0]);

        $names = (new RewardTaxModule())->baseQuery()->pluck('name')->all();

        $this->assertSame(['PPh 21', 'PPh 23'], $names);
    }
}
