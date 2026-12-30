<?php

namespace CoreBank\Master\Tests\Services;

use CoreBank\Master\Modules\Base\BankModule;
use CoreBank\Master\Modules\Base\MerchantModule;
use CoreBank\Master\Modules\Base\Models\Merchant;
use CoreBank\Master\Modules\Exceptions\ActionNotEnabledException;
use CoreBank\Master\Modules\Exceptions\ModuleAccessDeniedException;
use CoreBank\Master\Modules\Exceptions\ModuleValidationException;
use CoreBank\Master\Services\AuditService;
use CoreBank\Master\Services\CrudActionService;
use CoreBank\Master\Tests\TestCase;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class CrudActionServiceTest extends TestCase
{
    /**
     * Retrofit (Task 12): sejak create()/update()/delete() memeriksa feature
     * gate + permission, SEMUA test lama di file ini (yang selalu pakai
     * bankCode=demo, role=admin) butuh baris ini ada supaya tetap lolos
     * seperti sebelumnya — kecuali test yang SENGAJA menguji skenario ditolak.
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

    public function test_create_persists_a_new_row(): void
    {
        $model = (new CrudActionService())->create(new MerchantModule(), ['mid' => 'M001', 'name' => 'Toko Baru', 'status' => 'active'], 'demo', 'admin');

        $this->assertDatabaseHas('merchants', ['id' => $model->getKey(), 'name' => 'Toko Baru', 'status' => 'active']);
    }

    public function test_update_persists_changes_to_existing_row(): void
    {
        $model = (new CrudActionService())->create(new MerchantModule(), ['mid' => 'M002', 'name' => 'Nama Lama', 'status' => 'active'], 'demo', 'admin');

        (new CrudActionService())->update(new MerchantModule(), $model->getKey(), ['name' => 'Nama Baru'], 'demo', 'admin');

        $this->assertDatabaseHas('merchants', ['id' => $model->getKey(), 'name' => 'Nama Baru']);
    }

    public function test_delete_soft_deletes_instead_of_hard_deleting(): void
    {
        $model = (new CrudActionService())->create(new MerchantModule(), ['mid' => 'M003', 'name' => 'Toko Dihapus', 'status' => 'active'], 'demo', 'admin');

        (new CrudActionService())->delete(new MerchantModule(), $model->getKey(), 'demo', 'admin');

        $this->assertSoftDeleted('merchants', ['id' => $model->getKey()]);
    }

    public function test_soft_deleted_row_is_excluded_from_normal_queries(): void
    {
        $model = (new CrudActionService())->create(new MerchantModule(), ['mid' => 'M004', 'name' => 'Toko Dihapus', 'status' => 'active'], 'demo', 'admin');
        (new CrudActionService())->delete(new MerchantModule(), $model->getKey(), 'demo', 'admin');

        $this->assertNull(Merchant::find($model->getKey()));
    }

    public function test_create_throws_when_action_disabled(): void
    {
        $module = new class extends MerchantModule
        {
            public function actions(): array
            {
                return ['create' => false, 'update' => true, 'delete' => true, 'export' => true, 'import' => true];
            }
        };

        $this->expectException(ActionNotEnabledException::class);
        (new CrudActionService())->create($module, ['name' => 'Toko Baru', 'status' => 'active'], 'demo', 'admin');
    }

    public function test_create_ignores_fields_not_declared_in_form_fields(): void
    {
        $model = (new CrudActionService())->create(new MerchantModule(), [
            'mid' => 'M005',
            'name' => 'Toko Baru',
            'status' => 'active',
            'is_admin' => true,
        ], 'demo', 'admin');

        $this->assertArrayNotHasKey('is_admin', $model->getAttributes());
    }

    public function test_create_throws_module_validation_exception_when_rules_fail(): void
    {
        $this->expectException(ModuleValidationException::class);
        (new CrudActionService())->create(new MerchantModule(), ['status' => 'active'], 'demo', 'admin');
    }

    /**
     * Retrofit (Task 10): save() memicu Auditable yang menulis audit_logs DI
     * DALAM transaction yang sama (lihat retrofit di CrudActionService). Kalau
     * penulisan audit gagal, seluruh operasi — termasuk baris data bisnisnya —
     * harus ikut rollback, bukan best-effort.
     */
    public function test_create_rolls_back_entirely_when_audit_write_fails(): void
    {
        $this->app->bind(AuditService::class, fn () => new class extends AuditService
        {
            public function record(string $action, string $entityType, int|string $entityId, array $before, array $after, ?string $actor): void
            {
                throw new RuntimeException('audit sink down');
            }
        });

        $this->expectException(RuntimeException::class);

        try {
            (new CrudActionService())->create(new MerchantModule(), ['mid' => 'M900', 'name' => 'Toko Baru', 'status' => 'active'], 'demo', 'admin');
        } finally {
            $this->assertDatabaseMissing('merchants', ['name' => 'Toko Baru']);
        }
    }

    /**
     * Retrofit (Task 12): defense in depth — CrudActionService sendiri menolak
     * pemanggil tanpa akses, terlepas dari middleware/ModuleTable sama sekali.
     */
    public function test_create_throws_when_feature_inactive_even_called_directly(): void
    {
        DB::table('tenant_feature_flags')->where('module_key', 'merchant')->delete();

        $this->expectException(ModuleAccessDeniedException::class);
        (new CrudActionService())->create(new MerchantModule(), ['mid' => 'M910', 'name' => 'Toko Baru', 'status' => 'active'], 'demo', 'admin');
    }

    public function test_create_throws_when_role_lacks_permission_even_called_directly(): void
    {
        // Feature aktif (dari setUp()), tapi role 'teller' tidak punya baris
        // menu_permissions apa pun (hanya 'admin' yang di-seed di setUp()).
        $this->expectException(ModuleAccessDeniedException::class);
        (new CrudActionService())->create(new MerchantModule(), ['mid' => 'M911', 'name' => 'Toko Baru', 'status' => 'active'], 'demo', 'teller');
    }

    public function test_direct_call_denial_is_audited(): void
    {
        DB::table('tenant_feature_flags')->where('module_key', 'merchant')->delete();

        try {
            (new CrudActionService())->create(new MerchantModule(), ['mid' => 'M912', 'name' => 'Toko Baru', 'status' => 'active'], 'demo', 'admin');
        } catch (ModuleAccessDeniedException) {
        }

        $row = DB::table('audit_logs')->where('action', 'access_denied')->first();
        $this->assertNotNull($row);
        $after = json_decode($row->after, true);
        $this->assertSame('feature_inactive', $after['reason']);

        $this->assertDatabaseMissing('merchants', ['name' => 'Toko Baru']);
    }

    public function test_create_still_succeeds_when_both_checks_pass(): void
    {
        // Feature aktif + permission diizinkan sudah di-seed di setUp() secara
        // default untuk bankCode=demo/role=admin — regression check, persis
        // test_create_persists_a_new_row dari Task 6.
        $model = (new CrudActionService())->create(new MerchantModule(), ['mid' => 'M913', 'name' => 'Toko Baru', 'status' => 'active'], 'demo', 'admin');

        $this->assertSame('Toko Baru', $model->name);
    }

    /**
     * Bug yang sudah didokumentasikan di docblock validatedAttributes() sejak
     * awal ("Known limitation... flagged for future hardening") tapi belum
     * pernah dites — baru benar-benar kena sekarang karena ModuleForm (plan
     * 2026-12-24) adalah pemanggil UI pertama yang mengedit record TANPA
     * mengubah field unique-nya. Sebelum fix ini, update() di bawah akan
     * melempar ModuleValidationException ("mid sudah dipakai") padahal
     * mid-nya memang milik row yang sama yang sedang diupdate.
     */
    public function test_updating_a_record_without_changing_its_unique_field_does_not_fail_validation(): void
    {
        $merchant = Merchant::create(['mid' => 'MID100', 'name' => 'Toko Lama', 'status' => 'active']);

        $updated = (new CrudActionService())->update(
            new MerchantModule(),
            $merchant->getKey(),
            ['mid' => 'MID100', 'name' => 'Toko Baru'],
            'demo',
            'admin',
        );

        $this->assertSame('Toko Baru', $updated->name);
    }

    /**
     * Bank NTT batch: BankModule's model (ReffBank) has a manual, non-'id'
     * primary key (bank_code). ignoreCurrentRowOnUniqueRule() used to call
     * Rule::unique(...)->ignore($excludeId) without an idColumn, which
     * defaults to the literal column 'id' (see vendor Unique::ignore()) --
     * a column reff_bank doesn't have. Before the fix, updating any field on
     * a BankModule row (even leaving bank_code unchanged) throws, because the
     * unique-ignore clause references a nonexistent 'id' column.
     */
    public function test_updating_a_row_whose_model_has_a_non_id_primary_key_does_not_fail(): void
    {
        DB::table('tenant_feature_flags')->insert([
            'module_key' => 'bank',
            'active' => true,
            'activated_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('menu_permissions')->insert([
            'bank_code' => 'demo',
            'role' => 'admin',
            'module_key' => 'bank',
            'allowed' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $bank = (new CrudActionService())->create(new BankModule(), ['bank_code' => 'BCA', 'bank_name' => 'Bank BCA'], 'demo', 'admin');

        $updated = (new CrudActionService())->update(
            new BankModule(),
            $bank->getKey(),
            ['bank_code' => 'BCA', 'bank_name' => 'Bank Central Asia'],
            'demo',
            'admin',
        );

        $this->assertSame('Bank Central Asia', $updated->bank_name);
    }
}
