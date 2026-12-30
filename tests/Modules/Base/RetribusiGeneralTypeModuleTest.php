<?php

namespace CoreBank\Master\Tests\Modules\Base;

use CoreBank\Master\Modules\Base\RetribusiGeneralTypeModule;
use CoreBank\Master\Modules\Base\Models\ReffGeneralType;
use CoreBank\Master\Tests\TestCase;

class RetribusiGeneralTypeModuleTest extends TestCase
{
    public function test_declares_key_columns_and_slots(): void
    {
        $module = new RetribusiGeneralTypeModule();

        $this->assertSame('retribusi_general_type', $module->key());
        $this->assertSame(['general_type_id', 'keterangan', 'created_at'], array_column($module->columns(), 'key'));
        $this->assertSame(['header_actions', 'extra_columns', 'extra_filters'], array_keys($module->slots()));
    }

    public function test_base_query_targets_reff_general_type_table(): void
    {
        $this->assertSame('reff_general_type', (new RetribusiGeneralTypeModule())->baseQuery()->getModel()->getTable());
    }

    public function test_declares_standard_actions_but_not_export_import(): void
    {
        $actions = (new RetribusiGeneralTypeModule())->actions();

        $this->assertTrue($actions['create']);
        $this->assertTrue($actions['update']);
        $this->assertTrue($actions['delete']);
        $this->assertFalse($actions['export']);
        $this->assertFalse($actions['import']);
    }

    public function test_declares_form_fields_and_filters(): void
    {
        $module = new RetribusiGeneralTypeModule();

        $this->assertSame(['general_type_id', 'keterangan'], array_column($module->formFields(), 'key'));
        $this->assertSame(['keterangan'], array_column($module->filters(), 'key'));
    }
}
