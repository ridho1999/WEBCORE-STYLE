<?php

namespace CoreBank\Master\Tests\Contract;

use CoreBank\Master\Http\Livewire\ModuleTable;
use CoreBank\Master\Modules\Base\MerchantModule;
use CoreBank\Master\Modules\Base\Models\Merchant;
use CoreBank\Master\Modules\Exceptions\CustomActionNotAllowedException;
use CoreBank\Master\Modules\Exceptions\ModuleValidationException;
use CoreBank\Master\Modules\Filters\FilterTypeRegistry;
use CoreBank\Master\Modules\Support\ColumnOverrideResolver;
use CoreBank\Master\Modules\Support\FullOverrideResolver;
use CoreBank\Master\Services\CrudActionService;
use CoreBank\Master\Services\CustomActionService;
use CoreBank\Master\Services\ExportService;
use CoreBank\Master\Services\SessionGuardService;
use CoreBank\Master\Tests\Fixtures\ValidFullOverrideMerchantModule;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

/**
 * Merangkai Task 2-14 jadi satu pembuktian integrasi atas modul merchant
 * nyata — bukan sekadar type-check, tapi jalur nyata (DB, HTTP, Livewire)
 * yang dipakai bank sungguhan.
 */
class MerchantModuleContractTest extends ModuleContractTestCase
{
    /**
     * Prasyarat bersama untuk test yang lewat CrudActionService/ModuleTable/
     * route HTTP (semuanya memeriksa feature gate + menu permission sejak
     * retrofit Task 12) — test yang SENGAJA menguji skenario ditolak
     * menghapus/menghindari salah satu baris ini secara eksplisit di badan
     * testnya sendiri (lihat test_end_to_end_request_blocked_when_feature_inactive_even_if_permitted).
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

        // Retrofit (Task 16): EnforceSingleSession berjalan LEBIH DULU
        // daripada module.feature/module.permission di route test ini —
        // tanpa claim() di sini, request yang sudah login akan ter-419
        // duluan sebelum sempat diuji perilaku feature/permission-nya.
        app(SessionGuardService::class)->claim('demo', $id);
    }

    public function test_base_merchant_module_satisfies_contract(): void
    {
        $this->assertImplementsModuleContract(MerchantModule::class);
    }

    public function test_column_overridden_resolution_still_satisfies_contract(): void
    {
        $resolved = (new ColumnOverrideResolver())->resolve((new MerchantModule())->columns(), ['remove' => ['status']]);

        $this->assertColumnsAreOrdered($resolved, ['mid', 'name', 'created_at']);
    }

    public function test_full_override_resolution_still_satisfies_contract(): void
    {
        $resolved = (new FullOverrideResolver())->resolve('merchant', ValidFullOverrideMerchantModule::class);

        $this->assertImplementsModuleContract($resolved::class);
    }

    public function test_declared_filters_resolve_to_known_appliers(): void
    {
        foreach ((new MerchantModule())->filters() as $filter) {
            (new FilterTypeRegistry())->applierFor($filter['type']); // tidak melempar exception
        }

        $this->addToAssertionCount(1);
    }

    /**
     * MerchantModule asli (Task 2) tidak punya kolom 'nik' di columns() —
     * subclass anonim di sini menambahkannya, supaya kolom sensitif benar-
     * benar ikut diekspor dan bisa dibuktikan termasker (konsisten dengan
     * ruling yang sama di Task 13's ExportServiceTest).
     */
    public function test_standard_actions_and_export_work_end_to_end_with_masking(): void
    {
        // Merchant::create() (not a raw DB::table insert) so nik is written
        // through SensitiveCast, matching how a real row reaches this table
        // after the 2026-12-25 security review.
        Merchant::create([
            'mid' => 'M900',
            'name' => 'Toko Sensitif',
            'status' => 'active',
            'nik' => '3171000000000001',
        ]);

        $module = new class extends MerchantModule
        {
            public function columns(): array
            {
                return array_merge(parent::columns(), [
                    ['key' => 'nik', 'label' => 'NIK', 'order' => 5, 'format' => null, 'source' => null],
                ]);
            }
        };

        $stream = fopen('php://temp', 'w+');
        (new ExportService())->streamCsv($module, $stream);
        rewind($stream);
        $csv = stream_get_contents($stream);

        $this->assertStringNotContainsString('3171000000000001', $csv);
        $this->assertStringContainsString('********', $csv);
    }

    public function test_custom_action_still_requires_permission_like_standard_actions(): void
    {
        $id = DB::table('merchants')->insertGetId([
            'mid' => 'M901',
            'name' => 'Toko',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // setUp() menyeed izin modul dasar ('merchant'), TAPI BUKAN izin aksi
        // custom-nya sendiri ('merchant.reset_status') — CustomActionService
        // memeriksa izin aksi custom LEBIH DULU, persis seperti
        // CheckModulePermission memeriksa izin modul dasar pada aksi standar.
        $this->expectException(CustomActionNotAllowedException::class);

        try {
            (new CustomActionService())->run(new MerchantModule(), 'reset_status', $id, 'demo', 'admin');
        } finally {
            $this->assertDatabaseHas('merchants', ['id' => $id, 'status' => 'active']);
        }
    }

    public function test_module_table_lists_rows_via_cursor_without_offset(): void
    {
        $rows = [];
        for ($i = 1; $i <= 30; $i++) {
            $rows[] = [
                'mid' => sprintf('M%03d', $i),
                'name' => "Toko {$i}",
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }
        DB::table('merchants')->insert($rows);

        $test = Livewire::test(ModuleTable::class, ['moduleKey' => 'merchant', 'bankCode' => 'demo', 'role' => 'admin']);
        $page1Ids = array_column($test->get('rows'), 'id');

        $test->call('nextPage');
        $page2Ids = array_column($test->get('rows'), 'id');

        $this->assertEmpty(array_intersect($page1Ids, $page2Ids));
        $this->assertStringNotContainsString('<form', $test->html());
    }

    public function test_crud_action_service_rejects_undeclared_fields_and_invalid_input_end_to_end(): void
    {
        $model = (new CrudActionService())->create(
            new MerchantModule(),
            ['mid' => 'M902', 'name' => 'Toko', 'status' => 'active', 'is_admin' => true],
            'demo',
            'admin',
        );

        $this->assertArrayNotHasKey('is_admin', $model->getAttributes());

        $this->expectException(ModuleValidationException::class);

        (new CrudActionService())->create(
            new MerchantModule(),
            ['mid' => 'M903', 'name' => '', 'status' => 'active'],
            'demo',
            'admin',
        );
    }

    public function test_end_to_end_request_allowed_when_feature_active_and_permitted(): void
    {
        $this->actingAsRole('admin');

        $this->get('/modules/merchant')->assertOk();
    }

    public function test_end_to_end_request_blocked_when_feature_inactive_even_if_permitted(): void
    {
        // menu_permissions allowed=true tetap ada dari setUp(), TAPI
        // tenant_feature_flags dihapus di sini — membuktikan feature gate
        // tetap menolak terlepas dari permission yang sudah diizinkan.
        DB::table('tenant_feature_flags')->where('module_key', 'merchant')->delete();

        $this->actingAsRole('admin');

        $this->get('/modules/merchant')->assertForbidden();
    }
}
