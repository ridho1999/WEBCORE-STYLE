<?php

namespace CoreBank\Master\Tests\Modules\Base;

use CoreBank\Master\Modules\Base\LimitLakupandaiModule;
use CoreBank\Master\Modules\Base\Models\LakupandaiLimit;
use CoreBank\Master\Tests\TestCase;

class LimitLakupandaiModuleTest extends TestCase
{
    public function test_declares_key_columns_and_slots(): void
    {
        $module = new LimitLakupandaiModule();

        $this->assertSame('limit_lakupandai', $module->key());
        $this->assertSame(
            ['transaction_type', 'min_amount', 'max_amount', 'multiple_of', 'is_active', 'created_at'],
            array_column($module->columns(), 'key'),
        );
        $this->assertSame(['header_actions', 'extra_columns', 'extra_filters'], array_keys($module->slots()));
    }

    public function test_base_query_targets_reff_lakupandai_limit_table(): void
    {
        $this->assertSame(
            'reff_lakupandai_limit',
            (new LimitLakupandaiModule())->baseQuery()->getModel()->getTable(),
        );
    }

    public function test_declares_standard_actions_but_not_export_import(): void
    {
        $actions = (new LimitLakupandaiModule())->actions();

        $this->assertTrue($actions['create']);
        $this->assertTrue($actions['update']);
        $this->assertTrue($actions['delete']);
        $this->assertFalse($actions['export']);
        $this->assertFalse($actions['import']);
    }

    public function test_declares_form_fields_and_filters(): void
    {
        $module = new LimitLakupandaiModule();

        $this->assertSame(
            ['transaction_type', 'min_amount', 'max_amount', 'multiple_of', 'is_active'],
            array_column($module->formFields(), 'key'),
        );
        $this->assertSame(['transaction_type', 'is_active'], array_column($module->filters(), 'key'));
    }

    public function test_created_rows_are_returned_by_base_query(): void
    {
        LakupandaiLimit::create([
            'transaction_type' => 'Setor Tunai',
            'min_amount' => 10000,
            'max_amount' => 5000000,
            'multiple_of' => 10000,
            'is_active' => true,
        ]);
        LakupandaiLimit::create([
            'transaction_type' => 'Tarik Tunai',
            'min_amount' => 10000,
            'max_amount' => 2500000,
            'multiple_of' => 10000,
            'is_active' => false,
        ]);

        $types = (new LimitLakupandaiModule())->baseQuery()->orderBy('id')->pluck('transaction_type')->all();

        $this->assertSame(['Setor Tunai', 'Tarik Tunai'], $types);
    }
}
