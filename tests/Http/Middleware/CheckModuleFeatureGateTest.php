<?php

namespace CoreBank\Master\Tests\Http\Middleware;

use CoreBank\Master\Services\SessionGuardService;
use CoreBank\Master\Tests\TestCase;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\DB;

class CheckModuleFeatureGateTest extends TestCase
{
    /**
     * Retrofit (Task 16): EnforceSingleSession berjalan LEBIH DULU daripada
     * module.feature/module.permission di route test ini — tanpa claim() di
     * sini, request yang sudah login akan ter-419 duluan.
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

    public function test_blocks_direct_url_when_feature_inactive(): void
    {
        $response = $this->get('/modules/merchant');

        $response->assertForbidden();
    }

    public function test_allows_when_feature_active(): void
    {
        DB::table('tenant_feature_flags')->insert([
            'module_key' => 'merchant',
            'active' => true,
            'activated_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Retrofit (Task 12): route test ini sekarang juga dibungkus
        // module.permission:merchant, jadi test ini butuh izin role 'admin' juga
        // supaya tetap 200 OK — bukan hanya feature gate yang diuji di sini.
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
     * Retrofit (Task 12): CheckModuleFeatureGate (Task 9) sekarang mencatat
     * audit sebelum abort — AuditService (Task 10) belum ada saat Task 9 ditulis.
     */
    public function test_denied_request_is_audited(): void
    {
        $response = $this->get('/modules/merchant');

        $response->assertForbidden();

        $row = DB::table('audit_logs')->where('action', 'access_denied')->first();

        $this->assertNotNull($row);
        $after = json_decode($row->after, true);
        $this->assertSame('feature_inactive', $after['reason']);
    }
}
