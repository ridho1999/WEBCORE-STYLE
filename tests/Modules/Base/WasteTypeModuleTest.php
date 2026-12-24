<?php

namespace CoreBank\Master\Tests\Modules\Base;

use CoreBank\Master\Modules\Base\Models\WasteMemberType;
use CoreBank\Master\Modules\Base\WasteTypeModule;
use CoreBank\Master\Tests\TestCase;

class WasteTypeModuleTest extends TestCase
{
    public function test_declares_key_columns_and_slots(): void
    {
        $module = new WasteTypeModule();

        $this->assertSame('waste_type', $module->key());
        $this->assertSame(['keterangan', 'is_active', 'created_at'], array_column($module->columns(), 'key'));
        $this->assertSame(['header_actions', 'extra_columns', 'extra_filters'], array_keys($module->slots()));
    }

    public function test_base_query_targets_reff_waste_member_type_table(): void
    {
        $this->assertSame('reff_waste_member_type', (new WasteTypeModule())->baseQuery()->getModel()->getTable());
    }

    public function test_declares_standard_actions_but_not_export_import(): void
    {
        $actions = (new WasteTypeModule())->actions();

        $this->assertTrue($actions['create']);
        $this->assertTrue($actions['update']);
        $this->assertTrue($actions['delete']);
        $this->assertFalse($actions['export']);
        $this->assertFalse($actions['import']);
    }

    public function test_declares_form_fields_and_filters(): void
    {
        $module = new WasteTypeModule();

        $this->assertSame(['keterangan', 'is_active'], array_column($module->formFields(), 'key'));
        $this->assertSame(['keterangan', 'is_active'], array_column($module->filters(), 'key'));
    }

    public function test_created_rows_are_returned_by_base_query(): void
    {
        WasteMemberType::create(['keterangan' => 'Anggota Biasa', 'is_active' => true]);
        WasteMemberType::create(['keterangan' => 'Anggota Premium', 'is_active' => true]);

        $names = (new WasteTypeModule())->baseQuery()->orderBy('id')->pluck('keterangan')->all();

        $this->assertSame(['Anggota Biasa', 'Anggota Premium'], $names);
    }
}
