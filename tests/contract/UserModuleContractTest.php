<?php

namespace CoreBank\Master\Tests\Contract;

use CoreBank\Master\Modules\Base\Models\User;
use CoreBank\Master\Modules\Base\UserModule;
use CoreBank\Master\Modules\Exceptions\CustomActionNotAllowedException;
use CoreBank\Master\Services\CrudActionService;
use CoreBank\Master\Services\CustomActionService;
use CoreBank\Master\Services\SessionGuardService;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Sama seperti BrandModuleContractTest/RoleModuleContractTest, ditambah dua
 * pembuktian spesifik User (modul paling sensitif sejauh ini, lihat
 * keputusan brainstorming 2026-12-24): aksi custom 'block'/'reset_password'
 * butuh izinnya sendiri secara terpisah dari izin modul dasar ('user'),
 * persis pola reset_status (merchant) dan unlink_device (device).
 */
class UserModuleContractTest extends ModuleContractTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        DB::table('tenant_feature_flags')->insert([
            'module_key' => 'user',
            'active' => true,
            'activated_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('menu_permissions')->insert([
            'bank_code' => 'demo',
            'role' => 'admin',
            'module_key' => 'user',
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

    public function test_base_user_module_satisfies_contract(): void
    {
        $this->assertImplementsModuleContract(UserModule::class);
    }

    public function test_end_to_end_request_succeeds_for_a_permitted_role(): void
    {
        $this->actingAsRole('admin');

        $this->get('/modules/user')->assertOk();
    }

    public function test_end_to_end_request_blocked_when_feature_inactive_even_if_permitted(): void
    {
        DB::table('tenant_feature_flags')->where('module_key', 'user')->delete();

        $this->actingAsRole('admin');

        $this->get('/modules/user')->assertForbidden();
    }

    public function test_crud_action_service_creates_a_user_with_hashed_password_end_to_end(): void
    {
        app(CrudActionService::class)->create(
            new UserModule(),
            [
                'username' => 'dedi',
                'email' => 'dedi@example.test',
                'full_name' => 'Dedi',
                'status' => 'active',
                'password' => 'correct-horse-battery',
            ],
            'demo',
            'admin',
        );

        $stored = DB::table('users')->where('username', 'dedi')->first();

        $this->assertNotNull($stored);
        $this->assertNotSame('correct-horse-battery', $stored->password);
        $this->assertTrue(Hash::check('correct-horse-battery', $stored->password));
    }

    /**
     * Sama persis dengan MerchantModuleContractTest::
     * test_custom_action_still_requires_permission_like_standard_actions —
     * izin modul dasar ('user') TIDAK otomatis memberi izin aksi custom
     * 'user.block'.
     */
    public function test_block_action_requires_its_own_permission_separate_from_base_module_permission(): void
    {
        $user = User::create(['username' => 'budi2', 'email' => 'budi2@example.test', 'full_name' => 'Budi', 'password' => 'secret']);

        $this->expectException(CustomActionNotAllowedException::class);

        try {
            (new CustomActionService())->run(new UserModule(), 'block', $user->id, 'demo', 'admin');
        } finally {
            $this->assertSame('active', $user->fresh()->status);
        }
    }

    public function test_reset_password_action_requires_its_own_permission_separate_from_base_module_permission(): void
    {
        $user = User::create(['username' => 'budi3', 'email' => 'budi3@example.test', 'full_name' => 'Budi', 'password' => 'old-secret']);

        $this->expectException(CustomActionNotAllowedException::class);

        try {
            (new CustomActionService())->run(new UserModule(), 'reset_password', $user->id, 'demo', 'admin', ['password' => 'new-secret-123']);
        } finally {
            $this->assertTrue(Hash::check('old-secret', $user->fresh()->password));
        }
    }
}
