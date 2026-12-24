<?php

namespace CoreBank\Master\Tests\Modules\Base;

use CoreBank\Master\Modules\Base\Models\VehicleType;
use CoreBank\Master\Modules\Base\VehicleTypeModule;
use CoreBank\Master\Tests\TestCase;

class VehicleTypeModuleTest extends TestCase
{
    public function test_declares_key_columns_and_slots(): void
    {
        $module = new VehicleTypeModule();

        $this->assertSame('vehicle_type', $module->key());
        $this->assertSame(['name', 'is_active', 'created_at'], array_column($module->columns(), 'key'));
        $this->assertSame(['header_actions', 'extra_columns', 'extra_filters'], array_keys($module->slots()));
    }

    public function test_base_query_targets_reff_vehicle_type_table(): void
    {
        $this->assertSame('reff_vehicle_type', (new VehicleTypeModule())->baseQuery()->getModel()->getTable());
    }

    public function test_declares_standard_actions_but_not_export_import(): void
    {
        $actions = (new VehicleTypeModule())->actions();

        $this->assertTrue($actions['create']);
        $this->assertTrue($actions['update']);
        $this->assertTrue($actions['delete']);
        $this->assertFalse($actions['export']);
        $this->assertFalse($actions['import']);
    }

    public function test_declares_form_fields_and_filters(): void
    {
        $module = new VehicleTypeModule();

        $this->assertSame(['name', 'is_active'], array_column($module->formFields(), 'key'));
        $this->assertSame(['name', 'is_active'], array_column($module->filters(), 'key'));
    }

    public function test_created_rows_are_returned_by_base_query(): void
    {
        VehicleType::create(['name' => 'Motor', 'is_active' => true]);
        VehicleType::create(['name' => 'Mobil', 'is_active' => true]);

        $names = (new VehicleTypeModule())->baseQuery()->orderBy('id')->pluck('name')->all();

        $this->assertSame(['Motor', 'Mobil'], $names);
    }
}
