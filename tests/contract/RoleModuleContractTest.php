<?php

namespace CoreBank\Master\Tests\Contract;

use CoreBank\Master\Modules\Base\RoleModule;
use CoreBank\Master\Services\CrudActionService;
use CoreBank\Master\Services\SessionGuardService;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\DB;

/**
 * Sama seperti BrandModuleContractTest — modul keempat tanpa custom action,
 * membuktikan BrandModule memenuhi ModuleContract dan route produksi
 * /modules/{key} tetap bekerja untuk key keempat.
 */
class RoleModuleContractTest extends ModuleContractTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        DB::table('tenant_feature_flags')->insert([
            'module_key' => 'role',
            'active' => true,
            'activated_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('menu_permissions')->insert([
            'bank_code' => 'demo',
            'role' => 'admin',
            'module_key' => 'role',
            'allowed' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function actingAsRole(string $role, int|string $id = 1): void
    {
        $user = new class($id, $role) implements Authenticatable
        {
            public function __construct(public int|string $id, public string $role) {}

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

        $this->actingAs($user);

        app(SessionGuardService::class)->claim('demo', $id);
    }

    public function test_base_role_module_satisfies_contract(): void
    {
        $this->assertImplementsModuleContract(RoleModule::class);
    }

    public function test_end_to_end_request_succeeds_for_a_permitted_role(): void
    {
        $this->actingAsRole('admin');

        $this->get('/modules/role')->assertOk();
    }

    public function test_end_to_end_request_blocked_when_feature_inactive_even_if_permitted(): void
    {
        DB::table('tenant_feature_flags')->where('module_key', 'role')->delete();

        $this->actingAsRole('admin');

        $this->get('/modules/role')->assertForbidden();
    }

    public function test_crud_action_service_creates_and_lists_a_role_end_to_end(): void
    {
        app(CrudActionService::class)->create(
            new RoleModule(),
            ['description' => 'Supervisor', 'is_active' => true],
            'demo',
            'admin',
        );

        $this->assertDatabaseHas('roles', ['description' => 'Supervisor']);
    }
}
