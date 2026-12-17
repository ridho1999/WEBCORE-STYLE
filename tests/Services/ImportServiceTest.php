<?php

namespace CoreBank\Master\Tests\Services;

use CoreBank\Master\Modules\Base\MerchantModule;
use CoreBank\Master\Modules\Exceptions\ActionNotEnabledException;
use CoreBank\Master\Modules\Exceptions\ModuleAccessDeniedException;
use CoreBank\Master\Services\ImportService;
use CoreBank\Master\Tests\TestCase;
use Illuminate\Support\Facades\DB;

class ImportServiceTest extends TestCase
{
    /**
     * ImportService memanggil CrudActionService::create() (Task 6, diretrofit
     * Task 12) per baris — baris ini bukan bagian dari yang diuji file ini
     * (import), cuma prasyarat supaya baris-baris di bawah sampai ke titik
     * yang diuji alih-alih ditolak feature-gate/permission lebih dulu.
     */
    protected function setUp(): void
    {
        parent::setUp();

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
    }

    public function test_import_creates_rows_via_crud_action_service(): void
    {
        $stream = fopen('php://temp', 'w+');
        fwrite($stream, "mid,name,status\nM100,Toko Baru,active\n");
        rewind($stream);

        $result = (new ImportService())->importFromStream(new MerchantModule(), $stream, 'demo', 'admin');

        $this->assertSame(['imported' => 1, 'skipped' => 0], $result);
        $this->assertDatabaseHas('merchants', ['mid' => 'M100', 'name' => 'Toko Baru']);
    }

    public function test_import_skips_invalid_rows_without_aborting(): void
    {
        $stream = fopen('php://temp', 'w+');
        // Baris kedua: 'name' kosong — melanggar rule 'required' di formFields().
        fwrite($stream, "mid,name,status\nM101,Toko Valid,active\nM102,,active\n");
        rewind($stream);

        $result = (new ImportService())->importFromStream(new MerchantModule(), $stream, 'demo', 'admin');

        $this->assertSame(['imported' => 1, 'skipped' => 1], $result);
        $this->assertDatabaseHas('merchants', ['mid' => 'M101']);
        $this->assertDatabaseMissing('merchants', ['mid' => 'M102']);
    }

    public function test_import_throws_when_action_disabled(): void
    {
        $module = new class extends MerchantModule
        {
            public function actions(): array
            {
                return ['create' => true, 'update' => true, 'delete' => true, 'export' => true, 'import' => false];
            }
        };

        $stream = fopen('php://temp', 'w+');
        fwrite($stream, "mid,name,status\nM103,Toko,active\n");
        rewind($stream);

        $this->expectException(ActionNotEnabledException::class);
        (new ImportService())->importFromStream($module, $stream, 'demo', 'admin');
    }

    /**
     * Role 'teller' tidak punya baris menu_permissions apa pun (hanya
     * 'admin' yang di-seed di setUp()) — gagal di baris PERTAMA dengan
     * ModuleAccessDeniedException (bukan ModuleValidationException), jadi
     * menyebar dan membatalkan SELURUH import, bukan imported=0/skipped=3.
     */
    public function test_import_aborts_entirely_when_bank_role_not_permitted(): void
    {
        $stream = fopen('php://temp', 'w+');
        fwrite($stream, "mid,name,status\nM200,Toko A,active\nM201,Toko B,active\nM202,Toko C,active\n");
        rewind($stream);

        $this->expectException(ModuleAccessDeniedException::class);

        try {
            (new ImportService())->importFromStream(new MerchantModule(), $stream, 'demo', 'teller');
        } finally {
            $this->assertDatabaseMissing('merchants', ['mid' => 'M200']);
            $this->assertDatabaseMissing('merchants', ['mid' => 'M201']);
            $this->assertDatabaseMissing('merchants', ['mid' => 'M202']);
        }
    }
}
