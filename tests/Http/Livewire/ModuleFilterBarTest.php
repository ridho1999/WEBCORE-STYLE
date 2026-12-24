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

    /**
     * Fix review finding I4: "Terapkan" (applyFilters()) harus membuang
     * nilai kosong sama seperti applyFilter() per-keystroke — field partial
     * mengikat langsung ke "active.{key}" lewat wire:model, jadi
     * mengosongkan sebuah field lalu klik "Terapkan" sebelum fix ini
     * mengirim nilai kosong apa adanya, bukan "tidak memfilter".
     */
    public function test_terapkan_button_strips_an_emptied_text_filter_before_dispatching(): void
    {
        Livewire::test(ModuleFilterBar::class, ['moduleKey' => 'device', 'bankCode' => 'demo', 'role' => 'admin'])
            ->set('active.device_brand_id', '')
            ->call('applyFilters')
            ->assertDispatched('module-table:filters-updated', filters: []);
    }

    /**
     * date_range mengikat ke "active.{key}.from"/"active.{key}.to" (dua
     * sub-field, bukan satu wire:model) — keduanya kosong harus dianggap
     * "tidak memfilter sama sekali", bukan whereBetween('', '').
     */
    public function test_terapkan_button_strips_a_date_range_filter_whose_both_bounds_are_empty(): void
    {
        Livewire::test(ModuleFilterBar::class, ['moduleKey' => 'device', 'bankCode' => 'demo', 'role' => 'admin'])
            ->set('active.registered_at.from', '')
            ->set('active.registered_at.to', '')
            ->call('applyFilters')
            ->assertDispatched('module-table:filters-updated', filters: []);
    }
}
