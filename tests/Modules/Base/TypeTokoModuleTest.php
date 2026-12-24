<?php

namespace CoreBank\Master\Tests\Modules\Base;

use CoreBank\Master\Modules\Base\Models\TokoType;
use CoreBank\Master\Modules\Base\TypeTokoModule;
use CoreBank\Master\Tests\TestCase;

class TypeTokoModuleTest extends TestCase
{
    public function test_declares_key_columns_and_slots(): void
    {
        $module = new TypeTokoModule();

        $this->assertSame('type_toko', $module->key());
        $this->assertSame(['keterangan', 'is_active', 'created_at'], array_column($module->columns(), 'key'));
        $this->assertSame(['header_actions', 'extra_columns', 'extra_filters'], array_keys($module->slots()));
    }

    public function test_base_query_targets_reff_toko_type_table(): void
    {
        $this->assertSame('reff_toko_type', (new TypeTokoModule())->baseQuery()->getModel()->getTable());
    }

    public function test_declares_standard_actions_but_not_export_import(): void
    {
        $actions = (new TypeTokoModule())->actions();

        $this->assertTrue($actions['create']);
        $this->assertTrue($actions['update']);
        $this->assertTrue($actions['delete']);
        $this->assertFalse($actions['export']);
        $this->assertFalse($actions['import']);
    }

    public function test_declares_form_fields_and_filters(): void
    {
        $module = new TypeTokoModule();

        $this->assertSame(['keterangan', 'is_active'], array_column($module->formFields(), 'key'));
        $this->assertSame(['keterangan', 'is_active'], array_column($module->filters(), 'key'));
    }

    public function test_created_rows_are_returned_by_base_query(): void
    {
        TokoType::create(['keterangan' => 'Toko Kelontong', 'is_active' => true]);
        TokoType::create(['keterangan' => 'Toko Online', 'is_active' => false]);

        $names = (new TypeTokoModule())->baseQuery()->orderBy('id')->pluck('keterangan')->all();

        $this->assertSame(['Toko Kelontong', 'Toko Online'], $names);
    }
}
