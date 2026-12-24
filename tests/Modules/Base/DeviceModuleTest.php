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
        $this->activateDeviceFeature();
        $this->allowCustomActionPermission('demo', 'admin', 'device');
        $this->allowCustomActionPermission('demo', 'admin', 'device.unlink_device');
        $device = Device::create(['serial_number' => 'SN010', 'imei' => 'IMEI010', 'merchant_mid' => 'MID010']);

        app(CustomActionService::class)->run(new DeviceModule(), 'unlink_device', $device->id, 'demo', 'admin');

        $this->assertNull($device->fresh()->merchant_mid);
    }

    public function test_unlink_device_action_is_idempotent_when_already_unlinked(): void
    {
        $this->activateDeviceFeature();
        $this->allowCustomActionPermission('demo', 'admin', 'device');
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
     * seperti itu di codebase ini). CustomActionService::run() SENDIRI hanya
     * memeriksa MenuPermissionService::canAccess() untuk permission aksi
     * custom-nya sendiri ('device.unlink_device'), tidak pernah memeriksa
     * tenant_feature_flags.
     *
     * TAPI handler 'unlink_device' (DeviceModule::customActions()) memanggil
     * CrudActionService::update(), yang punya ensureAccessible()-nya SENDIRI
     * (feature flag device AKTIF + permission module_key='device', bukan
     * 'device.unlink_device') — gagal lewat ModuleAccessDeniedException kalau
     * baris-baris ini tidak ikut di-seed (bug yang ditemukan reviewer akhir,
     * lihat ledger ruling I1).
     */
    private function activateDeviceFeature(): void
    {
        DB::table('tenant_feature_flags')->insert([
            'module_key' => 'device',
            'active' => true,
            'activated_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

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
