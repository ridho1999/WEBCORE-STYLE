<?php

namespace CoreBank\Master\Tests\Services;

use CoreBank\Master\Modules\Base\MerchantModule;
use CoreBank\Master\Modules\Exceptions\CustomActionNotAllowedException;
use CoreBank\Master\Modules\Exceptions\CustomActionNotFoundException;
use CoreBank\Master\Modules\Exceptions\ModuleAccessDeniedException;
use CoreBank\Master\Services\CustomActionService;
use CoreBank\Master\Tests\TestCase;
use Illuminate\Support\Facades\DB;

class CustomActionServiceTest extends TestCase
{
    public function test_run_executes_handler_and_audits_when_permitted(): void
    {
        $id = DB::table('merchants')->insertGetId([
            'mid' => 'M001',
            'name' => 'Toko',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('tenant_feature_flags')->insert([
            'module_key' => 'merchant',
            'active' => true,
            'activated_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // DUA baris sengaja: izin aksi custom-nya sendiri DAN izin modul
        // dasarnya — handler reset_status tetap sebuah UPDATE ke merchant,
        // jadi butuh keduanya (lihat catatan permission ganda di plan).
        DB::table('menu_permissions')->insert([
            ['bank_code' => 'bank-a', 'role' => 'admin', 'module_key' => 'merchant.reset_status', 'allowed' => true, 'created_at' => now(), 'updated_at' => now()],
            ['bank_code' => 'bank-a', 'role' => 'admin', 'module_key' => 'merchant', 'allowed' => true, 'created_at' => now(), 'updated_at' => now()],
        ]);

        (new CustomActionService())->run(new MerchantModule(), 'reset_status', $id, 'bank-a', 'admin');

        $this->assertDatabaseHas('merchants', ['id' => $id, 'status' => 'inactive']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'custom:reset_status']);
    }

    public function test_run_throws_and_does_not_execute_handler_when_not_permitted(): void
    {
        $id = DB::table('merchants')->insertGetId([
            'mid' => 'M002',
            'name' => 'Toko',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->expectException(CustomActionNotAllowedException::class);

        try {
            (new CustomActionService())->run(new MerchantModule(), 'reset_status', $id, 'bank-a', 'admin');
        } finally {
            $this->assertDatabaseHas('merchants', ['id' => $id, 'status' => 'active']);
            $this->assertDatabaseMissing('audit_logs', ['action' => 'custom:reset_status']);
        }
    }

    public function test_run_throws_when_action_key_unknown(): void
    {
        $this->expectException(CustomActionNotFoundException::class);
        (new CustomActionService())->run(new MerchantModule(), 'does-not-exist', 1, 'bank-a', 'admin');
    }

    /**
     * CustomActionService::run() lolos pengecekannya sendiri (permission aksi
     * custom ada), TAPI handler internal (CrudActionService::update(), lewat
     * retrofit Task 12) melempar ModuleAccessDeniedException karena izin
     * modul dasar ('merchant') tidak ada — exception BEDA dari
     * CustomActionNotAllowedException, berasal dari tahap yang berbeda.
     */
    public function test_run_throws_when_custom_permission_granted_but_base_module_permission_missing(): void
    {
        $id = DB::table('merchants')->insertGetId([
            'mid' => 'M003',
            'name' => 'Toko',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('tenant_feature_flags')->insert([
            'module_key' => 'merchant',
            'active' => true,
            'activated_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('menu_permissions')->insert([
            'bank_code' => 'bank-a',
            'role' => 'admin',
            'module_key' => 'merchant.reset_status',
            'allowed' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        // TANPA baris 'merchant' secara sengaja.

        $this->expectException(ModuleAccessDeniedException::class);

        try {
            (new CustomActionService())->run(new MerchantModule(), 'reset_status', $id, 'bank-a', 'admin');
        } finally {
            $this->assertDatabaseHas('merchants', ['id' => $id, 'status' => 'active']);
        }
    }
}
