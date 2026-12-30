<?php

namespace CoreBank\Master\Tests\Modules\Base;

use CoreBank\Master\Modules\Base\TokoModule;
use CoreBank\Master\Modules\Base\Models\Toko;
use CoreBank\Master\Tests\TestCase;

class TokoModuleTest extends TestCase
{
    public function test_declares_key_columns_and_slots(): void
    {
        $module = new TokoModule();

        $this->assertSame('toko', $module->key());
        $this->assertSame(['toko_nm', 'mid', 'created_at'], array_column($module->columns(), 'key'));
        $this->assertSame(['header_actions', 'extra_columns', 'extra_filters'], array_keys($module->slots()));
    }

    public function test_base_query_targets_toko_table(): void
    {
        $this->assertSame('toko', (new TokoModule())->baseQuery()->getModel()->getTable());
    }

    public function test_declares_standard_actions_but_not_export_import(): void
    {
        $actions = (new TokoModule())->actions();

        $this->assertTrue($actions['create']);
        $this->assertTrue($actions['update']);
        $this->assertTrue($actions['delete']);
        $this->assertFalse($actions['export']);
        $this->assertFalse($actions['import']);
    }

    public function test_declares_form_fields_and_filters(): void
    {
        $module = new TokoModule();

        $this->assertSame(['toko_nm', 'mid'], array_column($module->formFields(), 'key'));
        $this->assertSame(['toko_nm', 'mid'], array_column($module->filters(), 'key'));
    }
}
