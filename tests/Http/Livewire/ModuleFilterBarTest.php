<?php

namespace CoreBank\Master\Tests\Http\Livewire;

use CoreBank\Master\Http\Livewire\ModuleFilterBar;
use CoreBank\Master\Tests\TestCase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

class ModuleFilterBarTest extends TestCase
{
    /**
     * Sama seperti ModuleTableTest/ModuleFormTest: mount() memanggil
     * ensureAccessible() (feature flag + menu_permissions untuk module_key
     * itu sendiri). Tidak ada helper activateFeature()/allowPermission() di
     * codebase ini — insert langsung.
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

    public function test_applying_a_filter_dispatches_the_active_set(): void
    {
        Livewire::test(ModuleFilterBar::class, ['moduleKey' => 'device', 'bankCode' => 'demo', 'role' => 'admin'])
            ->call('applyFilter', 'device_brand_id', '1')
            ->assertDispatched('module-table:filters-updated', filters: ['device_brand_id' => '1']);
    }

    public function test_applying_an_empty_value_clears_that_filter_instead_of_keeping_it(): void
    {
        Livewire::test(ModuleFilterBar::class, ['moduleKey' => 'device', 'bankCode' => 'demo', 'role' => 'admin'])
            ->call('applyFilter', 'device_brand_id', '1')
            ->call('applyFilter', 'device_brand_id', '')
            ->assertDispatched('module-table:filters-updated', filters: []);
    }

    public function test_clear_filters_resets_everything(): void
    {
        Livewire::test(ModuleFilterBar::class, ['moduleKey' => 'device', 'bankCode' => 'demo', 'role' => 'admin'])
            ->call('applyFilter', 'device_brand_id', '1')
            ->call('clearFilters')
            ->assertSet('active', []);
    }
}
