<?php

namespace CoreBank\Master\Tests\Http;

use CoreBank\Master\Services\SessionGuardService;
use CoreBank\Master\Tests\TestCase;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\DB;

class ModulePageUiTest extends TestCase
{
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

    private function activate(string $role, string $moduleKey): void
    {
        DB::table('tenant_feature_flags')->insert([
            'module_key' => $moduleKey,
            'active' => true,
            'activated_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('menu_permissions')->insert([
            'bank_code' => 'demo',
            'role' => $role,
            'module_key' => $moduleKey,
            'allowed' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_module_page_includes_the_compiled_stylesheet_link(): void
    {
        $this->actingAsRole('admin');
        $this->activate('admin', 'merchant');

        $response = $this->get('/modules/merchant');

        $response->assertOk();
        $response->assertSee(route('master.assets.css'), false);
    }

    public function test_module_page_sidebar_lists_accessible_modules_only(): void
    {
        $this->actingAsRole('admin');
        $this->activate('admin', 'merchant');
        $this->activate('admin', 'brand');
        // 'device' is feature-active but NOT permission-allowed for this role.
        DB::table('tenant_feature_flags')->insert([
            'module_key' => 'device',
            'active' => true,
            'activated_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->get('/modules/merchant');

        $response->assertOk();
        $response->assertSee(route('master.modules.merchant'), false);
        $response->assertSee(route('master.modules.brand'), false);
        $response->assertDontSee(route('master.modules.device'), false);
    }

    public function test_module_page_shows_the_bank_code_and_role_in_the_topbar(): void
    {
        $this->actingAsRole('teller');
        $this->activate('teller', 'merchant');

        $response = $this->get('/modules/merchant');

        $response->assertOk();
        $response->assertSee('DEMO');
        $response->assertSee('TELLER');
    }

    public function test_css_asset_route_serves_the_compiled_stylesheet(): void
    {
        $response = $this->get(route('master.assets.css'));

        $response->assertOk();
        $response->assertHeader('Content-Type', 'text/css; charset=utf-8');
    }
}
