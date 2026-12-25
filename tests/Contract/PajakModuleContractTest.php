<?php

namespace CoreBank\Master\Tests\Contract;

use CoreBank\Master\Modules\Base\Models\BusinessType;
use CoreBank\Master\Modules\Base\PajakModule;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\DB;

class PajakModuleContractTest extends ModuleContractTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        DB::table('tenant_feature_flags')->insert([
            'module_key' => 'pajak',
            'active' => true,
            'activated_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('menu_permissions')->insert([
            'bank_code' => 'demo',
            'role' => 'admin',
            'module_key' => 'pajak',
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

    public function test_base_pajak_module_satisfies_contract(): void
    {
        $this->assertImplementsModuleContract(PajakModule::class);
    }

    public function test_end_to_end_request_succeeds_for_a_permitted_role(): void
    {
        $this->actingAsRole('admin');

        $this->get('/modules/pajak')->assertOk();
    }

    public function test_end_to_end_request_blocked_when_feature_inactive_even_if_permitted(): void
    {
        DB::table('tenant_feature_flags')->where('module_key', 'pajak')->delete();

        $this->actingAsRole('admin');

        $this->get('/modules/pajak')->assertForbidden();
    }

    public function test_crud_action_service_creates_and_lists_a_row_end_to_end(): void
    {
        $businessType = BusinessType::create(['name' => 'Retail', 'percentage' => 1.5]);

        app(\CoreBank\Master\Services\CrudActionService::class)->create(
            new PajakModule(),
            ['business_type_id' => $businessType->id, 'tax_prs100' => 5.0, 'status' => true],
            'demo',
            'admin',
        );

        $this->assertDatabaseHas('reff_business_type_tax', ['business_type_id' => $businessType->id]);
    }
}
