<?php

namespace CoreBank\Master\Tests\Modules\Base;

use CoreBank\Master\Modules\Base\FeebasedProductModule;
use CoreBank\Master\Modules\Base\Models\ReffFeeBasedProduct;
use CoreBank\Master\Tests\TestCase;

class FeebasedProductModuleTest extends TestCase
{
    public function test_declares_key_columns_and_slots(): void
    {
        $module = new FeebasedProductModule();

        $this->assertSame('feebased_product', $module->key());
        $this->assertSame(['product_group_id', 'fee_based_id', 'is_percentage', 'value', 'created_at'], array_column($module->columns(), 'key'));
        $this->assertSame(['header_actions', 'extra_columns', 'extra_filters'], array_keys($module->slots()));
    }

    public function test_base_query_targets_reff_fee_based_product_table(): void
    {
        $this->assertSame('reff_fee_based_product', (new FeebasedProductModule())->baseQuery()->getModel()->getTable());
    }

    public function test_declares_standard_actions_but_not_export_import(): void
    {
        $actions = (new FeebasedProductModule())->actions();

        $this->assertTrue($actions['create']);
        $this->assertTrue($actions['update']);
        $this->assertTrue($actions['delete']);
        $this->assertFalse($actions['export']);
        $this->assertFalse($actions['import']);
    }

    public function test_declares_form_fields_and_filters(): void
    {
        $module = new FeebasedProductModule();

        $this->assertSame(['product_group_id', 'fee_based_id', 'is_percentage', 'value'], array_column($module->formFields(), 'key'));
        $this->assertSame(['product_group_id', 'fee_based_id'], array_column($module->filters(), 'key'));
    }
}
