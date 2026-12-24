<?php

namespace CoreBank\Master\Tests\Modules\Base;

use CoreBank\Master\Modules\Base\Models\Product;
use CoreBank\Master\Modules\Base\ProductModule;
use CoreBank\Master\Tests\TestCase;

class ProductModuleTest extends TestCase
{
    public function test_declares_key_columns_and_slots(): void
    {
        $module = new ProductModule();

        $this->assertSame('product', $module->key());
        $this->assertSame(['product_name', 'product_nominal', 'is_active', 'created_at'], array_column($module->columns(), 'key'));
        $this->assertSame(['header_actions', 'extra_columns', 'extra_filters'], array_keys($module->slots()));
    }

    public function test_base_query_targets_product_table(): void
    {
        $this->assertSame('product', (new ProductModule())->baseQuery()->getModel()->getTable());
    }

    public function test_declares_standard_actions_but_not_export_import(): void
    {
        $actions = (new ProductModule())->actions();

        $this->assertTrue($actions['create']);
        $this->assertTrue($actions['update']);
        $this->assertTrue($actions['delete']);
        $this->assertFalse($actions['export']);
        $this->assertFalse($actions['import']);
    }

    public function test_declares_form_fields_and_filters(): void
    {
        $module = new ProductModule();

        $this->assertSame(['product_name', 'product_nominal', 'is_active'], array_column($module->formFields(), 'key'));
        $this->assertSame(['product_name', 'is_active'], array_column($module->filters(), 'key'));
    }

    public function test_created_rows_are_returned_by_base_query(): void
    {
        Product::create(['product_name' => 'Voucher 50K', 'product_nominal' => 50000, 'is_active' => true]);
        Product::create(['product_name' => 'Voucher 100K', 'product_nominal' => 100000, 'is_active' => true]);

        $names = (new ProductModule())->baseQuery()->orderBy('id')->pluck('product_name')->all();

        $this->assertSame(['Voucher 50K', 'Voucher 100K'], $names);
    }
}
