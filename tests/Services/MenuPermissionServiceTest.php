<?php

namespace CoreBank\Master\Tests\Services;

use CoreBank\Master\Services\MenuPermissionService;
use CoreBank\Master\Tests\TestCase;
use Illuminate\Support\Facades\DB;

class MenuPermissionServiceTest extends TestCase
{
    public function test_allows_when_matching_row_exists_and_allowed(): void
    {
        DB::table('menu_permissions')->insert([
            'bank_code' => 'bank-a',
            'role' => 'admin',
            'module_key' => 'merchant',
            'allowed' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->assertTrue((new MenuPermissionService())->canAccess('bank-a', 'admin', 'merchant'));
    }

    public function test_denies_when_no_matching_row(): void
    {
        $this->assertFalse((new MenuPermissionService())->canAccess('bank-a', 'admin', 'merchant'));
    }

    public function test_role_name_does_not_leak_across_banks(): void
    {
        DB::table('menu_permissions')->insert([
            'bank_code' => 'bank-a',
            'role' => 'admin',
            'module_key' => 'merchant',
            'allowed' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $service = new MenuPermissionService();

        $this->assertTrue($service->canAccess('bank-a', 'admin', 'merchant'));
        $this->assertFalse($service->canAccess('bank-b', 'admin', 'merchant'));
    }
}
