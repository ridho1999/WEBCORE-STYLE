<?php

namespace CoreBank\Master\Tests\Contract;

use CoreBank\Master\Modules\Base\LimitLakupandaiModule;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\DB;

class LimitLakupandaiModuleContractTest extends ModuleContractTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        DB::table('tenant_feature_flags')->insert([
            'module_key' => 'limit_lakupandai',
            'active' => true,
            'activated_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('menu_permissions')->insert([
            'bank_code' => 'demo',
            'role' => 'admin',
            'module_key' => 'limit_lakupandai',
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

        app(\CoreBank\Master\Services\SessionGuardService::class)->claim('demo', $id);
    }

    public function test_base_limit_lakupandai_module_satisfies_contract(): void
    {
        $this->assertImplementsModuleContract(LimitLakupandaiModule::class);
    }

    public function test_end_to_end_request_succeeds_for_a_permitted_role(): void
    {
        $this->actingAsRole('admin');

        $this->get('/modules/limit_lakupandai')->assertOk();
    }

    public function test_end_to_end_request_blocked_when_feature_inactive_even_if_permitted(): void
    {
        DB::table('tenant_feature_flags')->where('module_key', 'limit_lakupandai')->delete();

        $this->actingAsRole('admin');

        $this->get('/modules/limit_lakupandai')->assertForbidden();
    }

    public function test_crud_action_service_creates_and_lists_a_row_end_to_end(): void
    {
        app(\CoreBank\Master\Services\CrudActionService::class)->create(
            new LimitLakupandaiModule(),
            [
                'transaction_type' => 'Setor Tunai',
                'min_amount' => 10000,
                'max_amount' => 5000000,
                'multiple_of' => 10000,
                'is_active' => true,
            ],
            'demo',
            'admin',
        );

        $this->assertDatabaseHas('reff_lakupandai_limit', ['transaction_type' => 'Setor Tunai']);
    }
}
