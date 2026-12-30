<?php

namespace CoreBank\Master\Tests\Modules\Base;

use CoreBank\Master\Modules\Base\RetribusiGeneralModule;
use CoreBank\Master\Modules\Base\Models\ReffGeneral;
use CoreBank\Master\Tests\TestCase;

class RetribusiGeneralModuleTest extends TestCase
{
    public function test_declares_key_columns_and_slots(): void
    {
        $module = new RetribusiGeneralModule();

        $this->assertSame('retribusi_general', $module->key());
        $this->assertSame(['general_id', 'keterangan', 'type_retribusi', 'created_at'], array_column($module->columns(), 'key'));
        $this->assertSame(['header_actions', 'extra_columns', 'extra_filters'], array_keys($module->slots()));
    }

    public function test_base_query_targets_reff_general_table(): void
    {
        $this->assertSame('reff_general', (new RetribusiGeneralModule())->baseQuery()->getModel()->getTable());
    }

    public function test_declares_standard_actions_but_not_export_import(): void
    {
        $actions = (new RetribusiGeneralModule())->actions();

        $this->assertTrue($actions['create']);
        $this->assertTrue($actions['update']);
        $this->assertTrue($actions['delete']);
        $this->assertFalse($actions['export']);
        $this->assertFalse($actions['import']);
    }

    public function test_declares_form_fields_and_filters(): void
    {
        $module = new RetribusiGeneralModule();

        $this->assertSame(['general_id', 'keterangan', 'type_retribusi'], array_column($module->formFields(), 'key'));
        $this->assertSame(['keterangan', 'type_retribusi'], array_column($module->filters(), 'key'));
    }
}
