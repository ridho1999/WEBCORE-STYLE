<?php

namespace CoreBank\Master\Tests\Modules\Base;

use CoreBank\Master\Modules\Base\Models\ReasonDevice;
use CoreBank\Master\Modules\Base\ReasonUnlinkDeviceModule;
use CoreBank\Master\Tests\TestCase;

class ReasonUnlinkDeviceModuleTest extends TestCase
{
    public function test_declares_key_columns_and_slots(): void
    {
        $module = new ReasonUnlinkDeviceModule();

        $this->assertSame('reason_unlink_device', $module->key());
        $this->assertSame(['reason', 'is_active', 'created_at'], array_column($module->columns(), 'key'));
        $this->assertSame(['header_actions', 'extra_columns', 'extra_filters'], array_keys($module->slots()));
    }

    public function test_base_query_targets_reff_reason_device_table(): void
    {
        $this->assertSame('reff_reason_device', (new ReasonUnlinkDeviceModule())->baseQuery()->getModel()->getTable());
    }

    public function test_declares_standard_actions_but_not_export_import(): void
    {
        $actions = (new ReasonUnlinkDeviceModule())->actions();

        $this->assertTrue($actions['create']);
        $this->assertTrue($actions['update']);
        $this->assertTrue($actions['delete']);
        $this->assertFalse($actions['export']);
        $this->assertFalse($actions['import']);
    }

    public function test_declares_form_fields_and_filters(): void
    {
        $module = new ReasonUnlinkDeviceModule();

        $this->assertSame(['reason', 'is_active'], array_column($module->formFields(), 'key'));
        $this->assertSame(['reason', 'is_active'], array_column($module->filters(), 'key'));
    }

    public function test_base_query_only_returns_unlink_type_rows(): void
    {
        ReasonDevice::create(['reason' => 'Ganti Device', 'type' => 'unlink', 'is_active' => true]);
        ReasonDevice::create(['reason' => 'Alasan Lain', 'type' => 'other', 'is_active' => true]);

        $reasons = (new ReasonUnlinkDeviceModule())->baseQuery()->orderBy('id')->pluck('reason')->all();

        $this->assertSame(['Ganti Device'], $reasons);
    }

    public function test_created_rows_default_to_unlink_type(): void
    {
        ReasonDevice::create(['reason' => 'Hilang']);

        $this->assertDatabaseHas('reff_reason_device', ['reason' => 'Hilang', 'type' => 'unlink']);
    }
}
