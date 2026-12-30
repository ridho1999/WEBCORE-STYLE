<?php

namespace CoreBank\Master\Tests\Contract;

use CoreBank\Master\Modules\Base\FeebasedProductModule;
use CoreBank\Master\Modules\Base\Models\FeeBased;
use CoreBank\Master\Modules\Base\Models\ProductGroup;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\DB;

class FeebasedProductModuleContractTest extends ModuleContractTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        DB::table('tenant_feature_flags')->insert([
            'module_key' => 'feebased_product',
            'active' => true,
            'activated_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('menu_permissions')->insert([
            'bank_code' => 'demo',
            'role' => 'admin',
            'module_key' => 'feebased_product',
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

    public function test_base_feebased_product_module_satisfies_contract(): void
    {
        $this->assertImplementsModuleContract(FeebasedProductModule::class);
    }

    public function test_end_to_end_request_succeeds_for_a_permitted_role(): void
    {
        $this->actingAsRole('admin');

        $this->get('/modules/feebased_product')->assertOk();
    }

    public function test_end_to_end_request_blocked_when_feature_inactive_even_if_permitted(): void
    {
        DB::table('tenant_feature_flags')->where('module_key', 'feebased_product')->delete();

        $this->actingAsRole('admin');

        $this->get('/modules/feebased_product')->assertForbidden();
    }

    public function test_crud_action_service_creates_and_lists_a_row_end_to_end(): void
    {
        ProductGroup::create(['product_group_id' => 'PG1', 'product_group_name' => 'Grup Sekolah']);
        FeeBased::create(['name' => 'Fee Admin', 'percentage' => 1.5]);

        app(\CoreBank\Master\Services\CrudActionService::class)->create(
            new FeebasedProductModule(),
            ['product_group_id' => 'PG1', 'fee_based_id' => 1, 'is_percentage' => true, 'value' => 2.5],
            'demo',
            'admin',
        );

        $this->assertDatabaseHas('reff_fee_based_product', ['product_group_id' => 'PG1', 'fee_based_id' => 1]);
    }
}
