<?php

namespace CoreBank\Master\Tests\Modules\Base;

use CoreBank\Master\Modules\Base\Models\RewardType;
use CoreBank\Master\Modules\Base\RewardModule;
use CoreBank\Master\Tests\TestCase;

class RewardModuleTest extends TestCase
{
    public function test_declares_key_columns_and_slots(): void
    {
        $module = new RewardModule();

        $this->assertSame('reward', $module->key());
        $this->assertSame(['name', 'percentage', 'created_at'], array_column($module->columns(), 'key'));
        $this->assertSame(['header_actions', 'extra_columns', 'extra_filters'], array_keys($module->slots()));
    }

    public function test_base_query_targets_reff_reward_type_table(): void
    {
        $this->assertSame('reff_reward_type', (new RewardModule())->baseQuery()->getModel()->getTable());
    }

    public function test_declares_standard_actions_but_not_export_import(): void
    {
        $actions = (new RewardModule())->actions();

        $this->assertTrue($actions['create']);
        $this->assertTrue($actions['update']);
        $this->assertTrue($actions['delete']);
        $this->assertFalse($actions['export']);
        $this->assertFalse($actions['import']);
    }

    public function test_declares_form_fields_and_filters(): void
    {
        $module = new RewardModule();

        $this->assertSame(['name', 'percentage'], array_column($module->formFields(), 'key'));
        $this->assertSame(['name'], array_column($module->filters(), 'key'));
    }

    public function test_created_rows_are_returned_by_base_query(): void
    {
        RewardType::create(['name' => 'Cashback', 'percentage' => 1.0]);
        RewardType::create(['name' => 'Poin', 'percentage' => 2.5]);

        $names = (new RewardModule())->baseQuery()->pluck('name')->all();

        $this->assertSame(['Cashback', 'Poin'], $names);
    }
}
