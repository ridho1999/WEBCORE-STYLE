<?php

namespace CoreBank\Master\Tests\Modules\Base;

use CoreBank\Master\Modules\Base\KotaModule;
use CoreBank\Master\Modules\Base\Models\Kota;
use CoreBank\Master\Tests\TestCase;

class KotaModuleTest extends TestCase
{
    public function test_declares_key_columns_and_slots(): void
    {
        $module = new KotaModule();

        $this->assertSame('kota', $module->key());
        $this->assertSame(['name_kota', 'kode_dati', 'is_active', 'created_at'], array_column($module->columns(), 'key'));
        $this->assertSame(['header_actions', 'extra_columns', 'extra_filters'], array_keys($module->slots()));
    }

    public function test_base_query_targets_reff_kota_table(): void
    {
        $this->assertSame('reff_kota', (new KotaModule())->baseQuery()->getModel()->getTable());
    }

    public function test_declares_standard_actions_but_not_export_import(): void
    {
        $actions = (new KotaModule())->actions();

        $this->assertTrue($actions['create']);
        $this->assertTrue($actions['update']);
        $this->assertTrue($actions['delete']);
        $this->assertFalse($actions['export']);
        $this->assertFalse($actions['import']);
    }

    public function test_declares_form_fields_and_filters(): void
    {
        $module = new KotaModule();

        $this->assertSame(['name_kota', 'kode_dati', 'is_active'], array_column($module->formFields(), 'key'));
        $this->assertSame(['name_kota', 'is_active'], array_column($module->filters(), 'key'));
    }

    public function test_created_rows_are_returned_by_base_query(): void
    {
        Kota::create(['name_kota' => 'Kota Bandung', 'is_active' => true]);
        Kota::create(['name_kota' => 'Kabupaten Bandung', 'kode_dati' => 'D1', 'is_active' => true]);

        $names = (new KotaModule())->baseQuery()->orderBy('id')->pluck('name_kota')->all();

        $this->assertSame(['Kota Bandung', 'Kabupaten Bandung'], $names);
    }
}
