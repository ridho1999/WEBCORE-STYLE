<?php

namespace CoreBank\Master\Tests\Http\Livewire;

use CoreBank\Master\Http\Livewire\ModuleForm;
use CoreBank\Master\Modules\Base\Models\Device;
use CoreBank\Master\Tests\TestCase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

class ModuleFormTest extends TestCase
{
    /**
     * Sama seperti ModuleTableTest: save() lewat CrudActionService memanggil
     * ensureAccessible() yang memeriksa KEDUA hal ini (feature flag DAN
     * menu_permissions untuk module_key itu sendiri, bukan permission custom
     * action) — tidak ada helper test seperti ini di codebase, jadi insert
     * langsung, meniru pola setUp() ModuleTableTest.
     */
    protected function setUp(): void
    {
        parent::setUp();

        DB::table('tenant_feature_flags')->insert([
            'module_key' => 'device',
            'active' => true,
            'activated_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('menu_permissions')->insert([
            'bank_code' => 'demo',
            'role' => 'admin',
            'module_key' => 'device',
            'allowed' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_create_mode_creates_a_device_via_crud_action_service(): void
    {
        Livewire::test(ModuleForm::class, ['moduleKey' => 'device', 'bankCode' => 'demo', 'role' => 'admin'])
            ->call('openCreate')
            ->set('values.serial_number', 'SN200')
            ->set('values.imei', 'IMEI200')
            ->call('save');

        $this->assertDatabaseHas('devices', ['serial_number' => 'SN200']);
    }

    public function test_edit_mode_prefills_values_from_the_given_row_without_a_second_query(): void
    {
        $device = Device::create(['serial_number' => 'SN201', 'imei' => 'IMEI201']);

        Livewire::test(ModuleForm::class, ['moduleKey' => 'device', 'bankCode' => 'demo', 'role' => 'admin'])
            ->call('openEdit', $device->id, $device->toArray())
            ->assertSet('values.serial_number', 'SN201');
    }

    public function test_validation_errors_from_crud_action_service_surface_on_the_component(): void
    {
        Livewire::test(ModuleForm::class, ['moduleKey' => 'device', 'bankCode' => 'demo', 'role' => 'admin'])
            ->call('openCreate')
            ->call('save')
            ->assertHasErrors('serial_number');
    }

    public function test_successful_save_dispatches_module_table_refresh(): void
    {
        Livewire::test(ModuleForm::class, ['moduleKey' => 'device', 'bankCode' => 'demo', 'role' => 'admin'])
            ->call('openCreate')
            ->set('values.serial_number', 'SN202')
            ->set('values.imei', 'IMEI202')
            ->call('save')
            ->assertDispatched('module-table:refresh');
    }
}
