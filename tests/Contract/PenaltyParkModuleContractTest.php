<?php

namespace CoreBank\Master\Tests\Contract;

use CoreBank\Master\Modules\Base\PenaltyParkModule;
use CoreBank\Master\Modules\Base\Models\ReffRetribution;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\DB;

class PenaltyParkModuleContractTest extends ModuleContractTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        DB::table('tenant_feature_flags')->insert([
            'module_key' => 'penalty_park',
            'active' => true,
            'activated_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('menu_permissions')->insert([
            'bank_code' => 'demo',
            'role' => 'admin',
            'module_key' => 'penalty_park',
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

    public function test_base_penalty_park_module_satisfies_contract(): void
    {
        $this->assertImplementsModuleContract(PenaltyParkModule::class);
    }

    public function test_end_to_end_request_succeeds_for_a_permitted_role(): void
    {
        $this->actingAsRole('admin');

        $this->get('/modules/penalty_park')->assertOk();
    }

    public function test_end_to_end_request_blocked_when_feature_inactive_even_if_permitted(): void
    {
        DB::table('tenant_feature_flags')->where('module_key', 'penalty_park')->delete();

        $this->actingAsRole('admin');

        $this->get('/modules/penalty_park')->assertForbidden();
    }

    public function test_crud_action_service_creates_and_lists_a_row_end_to_end(): void
    {
        $parkir = ReffRetribution::create(['name' => 'Retribusi Parkir']);

        app(\CoreBank\Master\Services\CrudActionService::class)->create(
            new PenaltyParkModule(),
            ['retribution_id' => $parkir->id, 'is_percentage' => false, 'amount' => 5000, 'percentage' => 0, 'is_active' => true],
            'demo',
            'admin',
        );

        $this->assertDatabaseHas('reff_penalty', ['amount' => 5000]);
    }
}
