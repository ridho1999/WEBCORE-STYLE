<?php

namespace CoreBank\Master\Tests\Modules\Base;

use CoreBank\Master\Modules\Base\Models\MerchantCategory;
use CoreBank\Master\Modules\Base\MerchantCategoryModule;
use CoreBank\Master\Tests\TestCase;

class MerchantCategoryModuleTest extends TestCase
{
    public function test_declares_key_columns_and_slots(): void
    {
        $module = new MerchantCategoryModule();

        $this->assertSame('merchant_category', $module->key());
        $this->assertSame(['category_code', 'category_nm', 'category_mdr', 'is_active', 'created_at'], array_column($module->columns(), 'key'));
        $this->assertSame(['header_actions', 'extra_columns', 'extra_filters'], array_keys($module->slots()));
    }

    public function test_base_query_targets_merchant_category_table(): void
    {
        $this->assertSame('merchant_category', (new MerchantCategoryModule())->baseQuery()->getModel()->getTable());
    }

    public function test_declares_standard_actions_but_not_export_import(): void
    {
        $actions = (new MerchantCategoryModule())->actions();

        $this->assertTrue($actions['create']);
        $this->assertTrue($actions['update']);
        $this->assertTrue($actions['delete']);
        $this->assertFalse($actions['export']);
        $this->assertFalse($actions['import']);
    }

    public function test_declares_form_fields_and_filters(): void
    {
        $module = new MerchantCategoryModule();

        $this->assertSame(['category_code', 'category_nm', 'category_mdr', 'is_active'], array_column($module->formFields(), 'key'));
        $this->assertSame(['category_nm', 'is_active'], array_column($module->filters(), 'key'));
    }

    public function test_created_rows_are_returned_by_base_query(): void
    {
        MerchantCategory::create(['category_code' => 'RTL', 'category_nm' => 'Retail', 'category_mdr' => 1.5, 'is_active' => true]);
        MerchantCategory::create(['category_code' => 'FNB', 'category_nm' => 'F&B', 'category_mdr' => 2.0, 'is_active' => true]);

        $codes = (new MerchantCategoryModule())->baseQuery()->orderBy('id')->pluck('category_code')->all();

        $this->assertSame(['RTL', 'FNB'], $codes);
    }
}
