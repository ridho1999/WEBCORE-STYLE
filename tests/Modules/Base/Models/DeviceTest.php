<?php

namespace CoreBank\Master\Tests\Modules\Base\Models;

use CoreBank\Master\Modules\Base\Models\Device;
use CoreBank\Master\Modules\Base\Models\DeviceBrand;
use CoreBank\Master\Modules\Base\Models\Merchant;
use CoreBank\Master\Tests\TestCase;

class DeviceTest extends TestCase
{
    public function test_brand_name_and_merchant_name_resolve_via_relations(): void
    {
        $brand = DeviceBrand::create(['name' => 'Ingenico']);
        $merchant = Merchant::create(['mid' => 'MID001', 'name' => 'Toko Maju']);

        $device = Device::create([
            'serial_number' => 'SN001',
            'imei' => 'IMEI001',
            'device_brand_id' => $brand->id,
            'merchant_mid' => $merchant->mid,
        ]);

        $this->assertSame('Ingenico', $device->fresh()->brand_name);
        $this->assertSame('Toko Maju', $device->fresh()->merchant_name);
    }

    public function test_brand_name_and_merchant_name_default_to_dash_when_unlinked(): void
    {
        $device = Device::create(['serial_number' => 'SN002', 'imei' => 'IMEI002']);

        $this->assertSame('-', $device->fresh()->brand_name);
        $this->assertSame('-', $device->fresh()->merchant_name);
    }

    public function test_device_creation_is_audited(): void
    {
        $device = Device::create(['serial_number' => 'SN003', 'imei' => 'IMEI003']);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'created',
            'entity_id' => (string) $device->id,
        ]);
    }
}
