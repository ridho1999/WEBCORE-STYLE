<?php

namespace CoreBank\Master\Tests\Http\Livewire;

use CoreBank\Master\Http\Livewire\SamsatSlipDepositDashboard;
use CoreBank\Master\Modules\Exceptions\ModuleAccessDeniedException;
use CoreBank\Master\Tests\TestCase;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\DB;
use Illuminate\View\ViewException;
use Livewire\Livewire;

class SamsatSlipDepositDashboardTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        DB::table('tenant_feature_flags')->insert([
            'module_key' => 'samsat_slip_deposit',
            'active' => true,
            'activated_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('menu_permissions')->insert([
            'bank_code' => 'demo',
            'role' => 'admin',
            'module_key' => 'samsat_slip_deposit',
            'allowed' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_mount_denies_access_when_feature_inactive(): void
    {
        DB::table('tenant_feature_flags')->where('module_key', 'samsat_slip_deposit')->delete();

        $this->actingAs($this->fakeUser(null));

        try {
            Livewire::test(SamsatSlipDepositDashboard::class, ['bankCode' => 'demo', 'role' => 'admin']);
            $this->fail('Expected ModuleAccessDeniedException (wrapped in ViewException) to be thrown.');
        } catch (ViewException $e) {
            $this->assertInstanceOf(ModuleAccessDeniedException::class, $e->getPrevious());
        }
    }

    public function test_full_access_user_defaults_to_provinsi_page(): void
    {
        $this->actingAs($this->fakeUser(null));

        Livewire::test(SamsatSlipDepositDashboard::class, ['bankCode' => 'demo', 'role' => 'admin'])
            ->assertSet('page', fn ($page) => $page['rc'] === 0 && $page['context']['full_access'] === true);
    }

    public function test_scoped_receiver_with_no_kota_shows_unresolvable_context(): void
    {
        DB::table('reff_instansi_receiver')->insert([
            'id' => 1,
            'instansi_receiver_name' => 'Bapenda Kapuas',
            'account_receiver' => 'Bapenda Kapuas',
            'account_no' => '123',
            'group' => 'kabkota',
            'kota_id' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($this->fakeUser(1));

        Livewire::test(SamsatSlipDepositDashboard::class, ['bankCode' => 'demo', 'role' => 'admin'])
            ->assertSet('page', fn ($page) => $page['rc'] === 403);
    }

    private function fakeUser(?int $instanceReceiverId)
    {
        return new class($instanceReceiverId) implements Authenticatable
        {
            public int $id = 1;

            public function __construct(public ?int $instance_receiver_id) {}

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
