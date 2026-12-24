<?php

namespace CoreBank\Master\Tests\Modules\Base;

use CoreBank\Master\Modules\Base\DeviceModule;
use CoreBank\Master\Modules\Base\Models\Device;
use CoreBank\Master\Modules\Base\Models\DeviceBrand;
use CoreBank\Master\Modules\Filters\FilterTypeRegistry;
use CoreBank\Master\Services\CustomActionService;
use CoreBank\Master\Tests\TestCase;
use Illuminate\Support\Facades\DB;

class DeviceModuleTest extends TestCase
{
    public function test_actions_declares_create_update_delete_but_not_export_import(): void
    {
        $actions = (new DeviceModule())->actions();

        $this->assertTrue($actions['create']);
        $this->assertTrue($actions['update']);
        $this->assertTrue($actions['delete']);
        $this->assertFalse($actions['export']);
        $this->assertFalse($actions['import']);
    }

    public function test_merchant_mid_is_a_declared_form_field(): void
    {
        $keys = array_column((new DeviceModule())->formFields(), 'key');

        $this->assertContains('merchant_mid', $keys);
    }

    public function test_unlink_device_action_clears_merchant_mid(): void
    {
        $this->allowCustomActionPermission('demo', 'admin', 'device.unlink_device');
        $device = Device::create(['serial_number' => 'SN010', 'imei' => 'IMEI010', 'merchant_mid' => 'MID010']);

        app(CustomActionService::class)->run(new DeviceModule(), 'unlink_device', $device->id, 'demo', 'admin');

        $this->assertNull($device->fresh()->merchant_mid);
    }

    public function test_unlink_device_action_is_idempotent_when_already_unlinked(): void
    {
        $this->allowCustomActionPermission('demo', 'admin', 'device.unlink_device');
        $device = Device::create(['serial_number' => 'SN011', 'imei' => 'IMEI011']);

        app(CustomActionService::class)->run(new DeviceModule(), 'unlink_device', $device->id, 'demo', 'admin');

        $this->assertNull($device->fresh()->merchant_mid);
    }

    public function test_filters_declares_brand_select_sourced_from_device_brands(): void
    {
        DeviceBrand::create(['name' => 'Verifone']);
        $filters = (new DeviceModule())->filters();
        $brandFilter = collect($filters)->firstWhere('key', 'device_brand_id');

        $this->assertSame('select', $brandFilter['type']);
        $this->assertContains(
            'Verifone',
            array_values(app(FilterTypeRegistry::class)->resolveSource($brandFilter['source'])),
        );
    }

    /**
     * Pola sama persis dengan setUp() di MerchantModuleContractTest — insert
     * langsung ke menu_permissions, bukan lewat helper (tidak ada helper
     * seperti itu di codebase ini). CustomActionService::run() hanya
     * memeriksa MenuPermissionService::canAccess() untuk permission aksi
     * custom-nya sendiri, tidak pernah memeriksa tenant_feature_flags.
     */
    private function allowCustomActionPermission(string $bankCode, string $role, string $permission): void
    {
        DB::table('menu_permissions')->insert([
            'bank_code' => $bankCode,
            'role' => $role,
            'module_key' => $permission,
            'allowed' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
