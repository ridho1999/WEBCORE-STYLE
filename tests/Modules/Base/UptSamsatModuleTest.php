<?php

namespace CoreBank\Master\Tests\Modules\Base;

use CoreBank\Master\Modules\Base\Models\Kota;
use CoreBank\Master\Modules\Base\Models\UptSamsat;
use CoreBank\Master\Modules\Base\UptSamsatModule;
use CoreBank\Master\Modules\Filters\FilterTypeRegistry;
use CoreBank\Master\Tests\TestCase;

class UptSamsatModuleTest extends TestCase
{
    public function test_declares_key_columns_and_slots(): void
    {
        $module = new UptSamsatModule();

        $this->assertSame('upt_samsat', $module->key());
        $this->assertSame(
            ['upt_samsat_name', 'upt_code', 'kota_name', 'payment_type', 'is_active', 'created_at'],
            array_column($module->columns(), 'key')
        );
        $this->assertSame(['header_actions', 'extra_columns', 'extra_filters'], array_keys($module->slots()));
    }

    public function test_base_query_targets_reff_upt_samsat_table(): void
    {
        $this->assertSame('reff_upt_samsat', (new UptSamsatModule())->baseQuery()->getModel()->getTable());
    }

    public function test_declares_standard_actions_but_not_export_import(): void
    {
        $actions = (new UptSamsatModule())->actions();

        $this->assertTrue($actions['create']);
        $this->assertTrue($actions['update']);
        $this->assertTrue($actions['delete']);
        $this->assertFalse($actions['export']);
        $this->assertFalse($actions['import']);
    }

    public function test_declares_form_fields_and_filters(): void
    {
        $module = new UptSamsatModule();

        $this->assertSame(['upt_samsat_name', 'upt_code', 'kota_id', 'payment_type', 'is_active'], array_column($module->formFields(), 'key'));
        $this->assertSame(['upt_samsat_name', 'kota_id', 'is_active'], array_column($module->filters(), 'key'));
    }

    public function test_kota_id_is_nullable_and_sourced_from_kota_table(): void
    {
        Kota::create(['name_kota' => 'Kota Bandung', 'is_active' => true]);

        $fields = array_column((new UptSamsatModule())->formFields(), null, 'key');

        $this->assertSame(['nullable', 'exists:reff_kota,id'], $fields['kota_id']['rules']);
        $this->assertContains(
            'Kota Bandung',
            array_values(app(FilterTypeRegistry::class)->resolveSource($fields['kota_id']['source'])),
        );
    }

    public function test_created_rows_are_returned_by_base_query(): void
    {
        $kota = Kota::create(['name_kota' => 'Kota Bandung', 'is_active' => true]);
        UptSamsat::create(['upt_samsat_name' => 'UPT Samsat Bandung', 'upt_code' => 'U001', 'kota_id' => $kota->id, 'is_active' => true]);

        $row = (new UptSamsatModule())->baseQuery()->first();

        $this->assertSame('Kota Bandung', $row->kota_name);
    }
}
