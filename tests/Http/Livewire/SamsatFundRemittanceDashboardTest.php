<?php

namespace CoreBank\Master\Tests\Http\Livewire;

use CoreBank\Master\Http\Livewire\SamsatFundRemittanceDashboard;
use CoreBank\Master\Modules\Exceptions\ModuleAccessDeniedException;
use CoreBank\Master\Tests\TestCase;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\DB;
use Illuminate\View\ViewException;
use Livewire\Livewire;

class SamsatFundRemittanceDashboardTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        DB::table('tenant_feature_flags')->insert([
            'module_key' => 'samsat_rekonsiliasi_dana',
            'active' => true,
            'activated_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('menu_permissions')->insert([
            'bank_code' => 'demo',
            'role' => 'admin',
            'module_key' => 'samsat_rekonsiliasi_dana',
            'allowed' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function seedOneTransaction(): void
    {
        DB::table('reff_kota')->insert(['id' => 1, 'name_kota' => 'Kota Satu', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('merchants')->insert(['mid' => 'M001', 'name' => 'Toko Samsat', 'status' => 'active', 'kota_id' => 1, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('devices')->insert(['serial_number' => 'SN-001', 'imei' => 'IMEI-001', 'merchant_mid' => 'M001', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('tax_transaction')->insert([
            'transaction_id' => 'TX-001',
            'mid' => 'M001',
            'transaction_status_id' => 0,
            'transaction_time' => now(),
            'samsat_pokok_pkb' => 100000,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_mount_denies_access_when_feature_inactive(): void
    {
        DB::table('tenant_feature_flags')->where('module_key', 'samsat_rekonsiliasi_dana')->delete();

        $this->actingAs($this->fakeUser());

        // Exception yang dilempar dari mount() (lifecycle hook SEBELUM
        // render) dibungkus Livewire jadi Illuminate\View\ViewException --
        // pola yang sama persis dengan ModuleTableTest (lihat komentar di
        // sana). ModuleAccessDeniedException sebenarnya tetap ada sebagai
        // getPrevious().
        try {
            Livewire::test(SamsatFundRemittanceDashboard::class, ['bankCode' => 'demo', 'role' => 'admin']);
            $this->fail('Expected ModuleAccessDeniedException (wrapped in ViewException) to be thrown.');
        } catch (ViewException $e) {
            $this->assertInstanceOf(ModuleAccessDeniedException::class, $e->getPrevious());
        }
    }

    public function test_mount_loads_all_four_tabs_of_data(): void
    {
        $this->seedOneTransaction();
        $this->actingAs($this->fakeUser());

        Livewire::test(SamsatFundRemittanceDashboard::class, ['bankCode' => 'demo', 'role' => 'admin'])
            ->assertSet('activeTab', 'ringkasan')
            ->assertSet('summary', fn ($summary) => array_key_exists('boxes', $summary))
            ->assertSet('distribusiProvinsi', fn ($d) => array_key_exists('rows', $d))
            ->assertSet('distribusiOpsen', fn ($d) => array_key_exists('rows', $d))
            ->assertSet('rincianPelimpahan', fn ($d) => array_key_exists('rows', $d));
    }

    public function test_set_tab_switches_active_tab(): void
    {
        $this->seedOneTransaction();
        $this->actingAs($this->fakeUser());

        Livewire::test(SamsatFundRemittanceDashboard::class, ['bankCode' => 'demo', 'role' => 'admin'])
            ->call('setTab', 'distribusi_opsen')
            ->assertSet('activeTab', 'distribusi_opsen');
    }

    public function test_apply_filters_reloads_data_with_new_date_range(): void
    {
        $this->seedOneTransaction();
        $this->actingAs($this->fakeUser());

        Livewire::test(SamsatFundRemittanceDashboard::class, ['bankCode' => 'demo', 'role' => 'admin'])
            ->set('filters.startDate', now()->addYear()->format('Y-m-d'))
            ->set('filters.endDate', now()->addYear()->addDay()->format('Y-m-d'))
            ->call('applyFilters')
            ->assertSet('summary', fn ($summary) => (float) $summary['boxes']['provinsi']['nominal'] === 0.0);
    }

    private function fakeUser()
    {
        return new class implements Authenticatable
        {
            public int $id = 1;

            public ?int $instance_receiver_id = null;

            public function getAuthIdentifierName()
            {
                return 'id';
            }

            public function getAuthIdentifier()
            {
                return $this->id;
            }

            public function getAuthPasswordName()
            {
                return 'password';
            }

            public function getAuthPassword()
            {
                return 'hashed';
            }

            public function getRememberToken()
            {
                return null;
            }

            public function setRememberToken($value) {}

            public function getRememberTokenName()
            {
                return 'remember_token';
            }
        };
    }
}
