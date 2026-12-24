<?php

namespace CoreBank\Master\Tests\Contract;

use CoreBank\Master\Services\SessionGuardService;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\DB;

/**
 * Mirip MerchantModuleContractTest::test_end_to_end_request_*, tapi untuk
 * modul kedua (device) — membuktikan route produksi /modules/{key} (Task 8)
 * benar-benar generik per key terdaftar di Registry, bukan cuma bekerja
 * untuk 'merchant'.
 */
class DeviceModuleContractTest extends ModuleContractTestCase
{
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

        // Sama seperti MerchantModuleContractTest::actingAsRole() — tanpa claim()
        // ini, EnforceSingleSession akan ter-419 duluan sebelum sempat menguji
        // module.feature/module.permission.
        app(SessionGuardService::class)->claim('demo', $id);
    }

    public function test_end_to_end_request_succeeds_for_a_permitted_role(): void
    {
        $this->actingAsRole('admin');

        $this->get('/modules/device')->assertOk();
    }

    public function test_end_to_end_request_blocked_when_feature_inactive_even_if_permitted(): void
    {
        // menu_permissions allowed=true tetap ada dari setUp(), TAPI
        // tenant_feature_flags dihapus di sini — sama seperti padanannya di
        // MerchantModuleContractTest.
        DB::table('tenant_feature_flags')->where('module_key', 'device')->delete();

        $this->actingAsRole('admin');

        $this->get('/modules/device')->assertForbidden();
    }
}
