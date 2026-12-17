<?php

namespace CoreBank\Master\Tests\Services;

use CoreBank\Master\Modules\Base\MerchantModule;
use CoreBank\Master\Modules\Base\Models\Merchant;
use CoreBank\Master\Modules\Exceptions\ActionNotEnabledException;
use CoreBank\Master\Modules\Exceptions\ModuleValidationException;
use CoreBank\Master\Services\AuditService;
use CoreBank\Master\Services\CrudActionService;
use CoreBank\Master\Tests\TestCase;
use RuntimeException;

class CrudActionServiceTest extends TestCase
{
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
}
