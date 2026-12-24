<?php

namespace CoreBank\Master\Tests\Modules\Base;

use CoreBank\Master\Modules\Base\Models\User;
use CoreBank\Master\Modules\Base\UserModule;
use CoreBank\Master\Services\CustomActionService;
use CoreBank\Master\Tests\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class UserModuleTest extends TestCase
{
    public function test_declares_key_columns_and_slots(): void
    {
        $module = new UserModule();

        $this->assertSame('user', $module->key());
        $this->assertSame(
            ['username', 'email', 'full_name', 'role_description', 'status', 'created_at'],
            array_column($module->columns(), 'key')
        );
        $this->assertSame(
            ['header_actions', 'extra_columns', 'extra_filters'],
            array_keys($module->slots())
        );
    }

    public function test_base_query_targets_users_table(): void
    {
        $module = new UserModule();

        $this->assertSame('users', $module->baseQuery()->getModel()->getTable());
    }

    public function test_declares_standard_actions_but_not_export_import(): void
    {
        $actions = (new UserModule())->actions();

        $this->assertTrue($actions['create']);
        $this->assertTrue($actions['update']);
        $this->assertTrue($actions['delete']);
        $this->assertFalse($actions['export']);
        $this->assertFalse($actions['import']);
    }

    public function test_declares_form_fields_including_password(): void
    {
        $keys = array_column((new UserModule())->formFields(), 'key');

        $this->assertSame(['username', 'email', 'full_name', 'role_id', 'status', 'password'], $keys);
    }

    public function test_password_field_is_required_on_create_and_rendered_as_password_type(): void
    {
        $field = collect((new UserModule())->formFields())->firstWhere('key', 'password');

        $this->assertSame('password', $field['type']);
        $this->assertSame(['required', 'string', 'min:8'], $field['rules']);
    }

    public function test_declares_block_and_reset_password_custom_actions(): void
    {
        $actions = (new UserModule())->customActions();

        $this->assertSame(['block', 'reset_password'], array_keys($actions));
        $this->assertSame('user.block', $actions['block']['permission']);
        $this->assertSame('user.reset_password', $actions['reset_password']['permission']);
    }

    public function test_block_action_sets_status_to_blocked(): void
    {
        $this->activateUserFeature();
        $this->allowPermission('demo', 'admin', 'user');
        $this->allowPermission('demo', 'admin', 'user.block');
        $user = User::create(['username' => 'u1', 'email' => 'u1@example.test', 'full_name' => 'U1', 'password' => 'secret']);

        app(CustomActionService::class)->run(new UserModule(), 'block', $user->id, 'demo', 'admin');

        $this->assertSame('blocked', $user->fresh()->status);
    }

    public function test_reset_password_action_hashes_the_new_password_from_payload(): void
    {
        $this->activateUserFeature();
        $this->allowPermission('demo', 'admin', 'user');
        $this->allowPermission('demo', 'admin', 'user.reset_password');
        $user = User::create(['username' => 'u2', 'email' => 'u2@example.test', 'full_name' => 'U2', 'password' => 'old-secret']);

        app(CustomActionService::class)->run(
            new UserModule(),
            'reset_password',
            $user->id,
            'demo',
            'admin',
            ['password' => 'new-secret-123'],
        );

        $this->assertTrue(Hash::check('new-secret-123', $user->fresh()->password));
        $this->assertFalse(Hash::check('old-secret', $user->fresh()->password));
    }

    private function activateUserFeature(): void
    {
        DB::table('tenant_feature_flags')->insert([
            'module_key' => 'user',
            'active' => true,
            'activated_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function allowPermission(string $bankCode, string $role, string $permission): void
    {
        DB::table('menu_permissions')->insert([
            'bank_code' => $bankCode,
            'role' => $role,
            'module_key' => $permission,
            'allowed' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
