<?php

namespace CoreBank\Master\Tests\Modules\Base;

use CoreBank\Master\Modules\Base\KodeCabangModule;
use CoreBank\Master\Modules\Base\Models\Cabang;
use CoreBank\Master\Modules\Base\Models\Kota;
use CoreBank\Master\Modules\Filters\FilterTypeRegistry;
use CoreBank\Master\Tests\TestCase;

class KodeCabangModuleTest extends TestCase
{
    public function test_declares_key_columns_and_slots(): void
    {
        $module = new KodeCabangModule();

        $this->assertSame('kode_cabang', $module->key());
        $this->assertSame(
            ['name_cabang', 'kode_cabang', 'kota_name', 'jenis_cabang', 'is_active', 'created_at'],
            array_column($module->columns(), 'key')
        );
        $this->assertSame(['header_actions', 'extra_columns', 'extra_filters'], array_keys($module->slots()));
    }

    public function test_base_query_targets_reff_cabang_table(): void
    {
        $this->assertSame('reff_cabang', (new KodeCabangModule())->baseQuery()->getModel()->getTable());
    }

    public function test_declares_standard_actions_but_not_export_import(): void
    {
        $actions = (new KodeCabangModule())->actions();

        $this->assertTrue($actions['create']);
        $this->assertTrue($actions['update']);
        $this->assertTrue($actions['delete']);
        $this->assertFalse($actions['export']);
        $this->assertFalse($actions['import']);
    }

    public function test_declares_form_fields_and_filters(): void
    {
        $module = new KodeCabangModule();

        $this->assertSame(['name_cabang', 'kode_cabang', 'kota_id', 'jenis_cabang', 'is_active'], array_column($module->formFields(), 'key'));
        $this->assertSame(['name_cabang', 'kota_id', 'is_active'], array_column($module->filters(), 'key'));
    }

    public function test_kota_id_is_nullable_and_sourced_from_kota_table(): void
    {
        Kota::create(['name_kota' => 'Kota Bandung', 'is_active' => true]);

        $fields = array_column((new KodeCabangModule())->formFields(), null, 'key');

        $this->assertSame(['nullable', 'exists:reff_kota,id'], $fields['kota_id']['rules']);
        $this->assertContains(
            'Kota Bandung',
            array_values(app(FilterTypeRegistry::class)->resolveSource($fields['kota_id']['source'])),
        );
    }

    public function test_cabang_without_kota_shows_dash_for_kota_name(): void
    {
        $cabang = Cabang::create(['name_cabang' => 'Cabang Pusat', 'kode_cabang' => 'C001', 'jenis_cabang' => 'pusat', 'is_active' => true]);

        $this->assertSame('-', $cabang->kota_name);
    }

    public function test_created_rows_are_returned_by_base_query(): void
    {
        $kota = Kota::create(['name_kota' => 'Kota Bandung', 'is_active' => true]);
        Cabang::create(['name_cabang' => 'Cabang Bandung', 'kode_cabang' => 'C002', 'kota_id' => $kota->id, 'jenis_cabang' => 'cabang', 'is_active' => true]);

        $row = (new KodeCabangModule())->baseQuery()->first();

        $this->assertSame('Kota Bandung', $row->kota_name);
    }
}
