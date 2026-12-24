<?php

namespace CoreBank\Master\Tests\Http\Middleware;

use CoreBank\Master\Services\SessionGuardService;
use CoreBank\Master\Tests\TestCase;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\DB;

class CheckModulePermissionTest extends TestCase
{
    /**
     * Retrofit (Task 16): EnforceSingleSession sekarang berjalan LEBIH DULU
     * daripada module.feature/module.permission di route test ini (lihat
     * MasterServiceProvider — dipasang di akhir grup 'web', route ini
     * expand 'web' SEBELUM alias module.feature/module.permission). Tanpa
     * claim() di sini, SEMUA request di file ini akan ter-419 duluan
     * sebelum sempat diuji perilaku module.permission yang sebenarnya.
     */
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

    private function activateFeature(): void
    {
        DB::table('tenant_feature_flags')->insert([
            'module_key' => 'merchant',
            'active' => true,
            'activated_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_denies_request_without_permission(): void
    {
        // Feature harus aktif dulu supaya request benar-benar sampai ke
        // module.permission (bukan ditolak lebih dulu oleh module.feature).
        $this->activateFeature();
        $this->actingAsRole('teller');

        $response = $this->get('/modules/merchant');

        $response->assertForbidden();
    }

    public function test_allows_request_with_permission(): void
    {
        $this->activateFeature();

        DB::table('menu_permissions')->insert([
            'bank_code' => 'demo',
            'role' => 'admin',
            'module_key' => 'merchant',
            'allowed' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAsRole('admin');

        $response = $this->get('/modules/merchant');

        $response->assertOk();
    }

    /**
     * CoreBank\Master\Modules\Base\Models\User::role() is an Eloquent
     * BelongsTo relation, so ->role on a real User model is a Role object,
     * not a string -- a host app whose Authenticatable is that User model
     * would otherwise hand this middleware a Role object where
     * MenuPermissionService::canAccess(string $role, ...) requires a
     * string, a TypeError that would 500 every permission-checked request.
     * Simulated here with a duck-typed object (an anonymous class exposing
     * ->description) rather than the real Role Eloquent model, since this
     * middleware must tolerate either shape without depending on Eloquent.
     */
    private function actingAsRoleObject(string $roleDescription, int|string $id = 1): void
    {
        $roleObject = new class($roleDescription)
        {
            public function __construct(public string $description) {}
        };

        $user = new class($id, $roleObject) implements Authenticatable
        {
            public function __construct(public int|string $id, public object $role) {}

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

    public function test_allows_request_when_auth_user_role_is_a_relation_object_not_a_string(): void
    {
        $this->activateFeature();

        DB::table('menu_permissions')->insert([
            'bank_code' => 'demo',
            'role' => 'admin',
            'module_key' => 'merchant',
            'allowed' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAsRoleObject('admin');

        $response = $this->get('/modules/merchant');

        $response->assertOk();
    }

    public function test_denied_request_is_audited(): void
    {
        $this->activateFeature();
        $this->actingAsRole('teller');

        $this->get('/modules/merchant');

        $row = DB::table('audit_logs')->where('action', 'access_denied')->first();

        $this->assertNotNull($row);
        $after = json_decode($row->after, true);
        $this->assertSame('permission_denied', $after['reason']);
    }
}
