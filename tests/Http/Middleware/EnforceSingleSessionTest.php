<?php

namespace CoreBank\Master\Tests\Http\Middleware;

use CoreBank\Master\Services\SessionGuardService;
use CoreBank\Master\Tests\TestCase;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\DB;

class EnforceSingleSessionTest extends TestCase
{
    private function fakeUser(int|string $id, string $role = 'admin'): Authenticatable
    {
        return new class($id, $role) implements Authenticatable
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
    }

    public function test_guest_request_passes_through_untouched(): void
    {
        $response = $this->get('/modules/merchant');

        // Tetap kena module.feature (flag belum aktif) → 403, BUKAN 419 —
        // pembuktian EnforceSingleSession tidak ikut campur untuk guest.
        $response->assertStatus(403);
    }

    public function test_authenticated_request_with_current_token_passes(): void
    {
        DB::table('tenant_feature_flags')->insert([
            'module_key' => 'merchant',
            'active' => true,
            'activated_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('menu_permissions')->insert([
            'bank_code' => 'demo',
            'role' => 'admin',
            'module_key' => 'merchant',
            'allowed' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $user = $this->fakeUser(1);
        $this->actingAs($user);

        // claim() SENDIRI sudah menyimpan token ke sesi request yang sedang
        // berjalan (lihat SessionGuardService) — tidak perlu di-set ulang
        // manual sesudahnya.
        app(SessionGuardService::class)->claim('demo', $user->getAuthIdentifier());

        $response = $this->get('/modules/merchant');

        $response->assertOk();
    }

    /**
     * Ruling: plan menulis claim() DIPANGGIL SETELAH session() diisi
     * 'token-lama', tanpa menyadari bahwa claim() itu sendiri langsung
     * menimpa nilai sesi dengan token BARU (lihat SessionGuardService) —
     * kalau diikuti literal, sesi test ini akan berakhir memegang token
     * BARU (bukan yang lama), sehingga isCurrent() balik jadi true dan
     * request TIDAK ter-419, bertentangan dengan assertion test ini
     * sendiri. Baris session() KEDUA di bawah mengembalikan nilai sesi ke
     * 'token-lama' setelah claim(), merepresentasikan sesi/perangkat INI
     * yang masih memegang token basi walau sebuah login lain (disimulasikan
     * oleh claim()) baru saja menggantikannya.
     */
    public function test_stale_session_token_is_logged_out_and_aborted(): void
    {
        $user = $this->fakeUser(2);
        $this->actingAs($user);

        session(['master.active_session_token' => 'token-lama']);
        app(SessionGuardService::class)->claim('demo', $user->getAuthIdentifier());
        session(['master.active_session_token' => 'token-lama']);

        $response = $this->get('/modules/merchant');

        $response->assertStatus(419);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'session_kicked',
            'entity_id' => (string) $user->getAuthIdentifier(),
        ]);
        $this->assertGuest();
    }
}
