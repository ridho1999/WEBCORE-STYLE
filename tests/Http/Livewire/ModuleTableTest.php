<?php

namespace CoreBank\Master\Tests\Http\Livewire;

use CoreBank\Master\Http\Livewire\ModuleTable;
use CoreBank\Master\Modules\Base\Models\Device;
use CoreBank\Master\Modules\Base\Models\DeviceBrand;
use CoreBank\Master\Modules\Base\Models\Merchant;
use CoreBank\Master\Modules\Exceptions\CustomActionNotAllowedException;
use CoreBank\Master\Modules\Exceptions\ModuleAccessDeniedException;
use CoreBank\Master\Tests\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\View\ViewException;
use Livewire\Livewire;

class ModuleTableTest extends TestCase
{
    /**
     * Retrofit (Task 12): sejak mount() memeriksa feature gate + permission,
     * SEMUA test di file ini (yang selalu pakai bankCode=demo, role=admin,
     * moduleKey=merchant) butuh baris ini ada supaya tetap lolos seperti
     * sebelumnya — kecuali test yang SENGAJA menguji skenario ditolak di bawah,
     * yang menghapus/menghindari salah satu baris ini secara eksplisit.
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

    private function seedMerchants(int $count): void
    {
        $rows = [];

        for ($i = 1; $i <= $count; $i++) {
            $rows[] = [
                'mid' => sprintf('M%03d', $i),
                'name' => "Toko {$i}",
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }

        DB::table('merchants')->insert($rows);
    }

    public function test_mounts_with_first_page_of_rows(): void
    {
        $this->seedMerchants(30);

        Livewire::test(ModuleTable::class, ['moduleKey' => 'merchant', 'bankCode' => 'demo', 'role' => 'admin'])
            ->assertSet('rows', fn ($rows) => count($rows) === 25)
            ->assertSet('hasMore', true);
    }

    public function test_next_page_replaces_rows_with_next_batch_instead_of_appending(): void
    {
        $this->seedMerchants(30);

        Livewire::test(ModuleTable::class, ['moduleKey' => 'merchant', 'bankCode' => 'demo', 'role' => 'admin'])
            ->call('nextPage')
            ->assertSet('rows', fn ($rows) => count($rows) === 5)
            ->assertSet('hasMore', false);
    }

    public function test_previous_page_returns_to_prior_batch(): void
    {
        $this->seedMerchants(30);

        Livewire::test(ModuleTable::class, ['moduleKey' => 'merchant', 'bankCode' => 'demo', 'role' => 'admin'])
            ->call('nextPage')
            ->call('previousPage')
            ->assertSet('rows', fn ($rows) => count($rows) === 25);
    }

    public function test_rendered_view_contains_no_html_form_element(): void
    {
        $this->seedMerchants(5);

        $html = Livewire::test(ModuleTable::class, ['moduleKey' => 'merchant', 'bankCode' => 'demo', 'role' => 'admin'])->html();

        $this->assertStringNotContainsString('<form', $html);
    }

    public function test_rendered_view_escapes_stored_xss_payload_in_row_data(): void
    {
        DB::table('merchants')->insert([
            'mid' => 'M1',
            'name' => '<script>alert(1)</script>',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $html = Livewire::test(ModuleTable::class, ['moduleKey' => 'merchant', 'bankCode' => 'demo', 'role' => 'admin'])->html();

        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
    }

    /**
     * Retrofit kritis (Task 8): bukti bahwa override bank sekarang benar-benar
     * berefek lewat ModuleTable, bukan cuma lolos saat resolver diuji manual.
     * Jika ModuleTable::loadPage() masih memakai Registry::resolveBase() (jalur
     * lama, Task 4-7), test ini GAGAL (count === 2, bukan 1) karena file
     * overrides/queries/merchant.php tidak pernah dibaca sama sekali.
     */
    public function test_mount_reflects_query_override_end_to_end(): void
    {
        config(['master.bank_config_path' => __DIR__.'/../../Fixtures/bank.config.query-override.php']);

        DB::table('merchants')->insert([
            ['mid' => 'M001', 'name' => 'Toko Aktif', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()],
            ['mid' => 'M002', 'name' => 'Toko Nonaktif', 'status' => 'inactive', 'created_at' => now(), 'updated_at' => now()],
        ]);

        Livewire::test(ModuleTable::class, ['moduleKey' => 'merchant', 'bankCode' => 'demo', 'role' => 'admin'])
            ->assertSet('rows', fn ($rows) => count($rows) === 1);
    }

    /**
     * Retrofit (Task 11 — celah PDP): sebelum ini, kolom sensitif (nik) hanya
     * tersamar di audit log/export, TETAP PLAINTEXT di $rows yang benar-benar
     * sampai ke layar (dan ke payload Livewire sisi klien).
     */
    public function test_rendered_rows_mask_sensitive_columns(): void
    {
        // Merchant::create() (not a raw DB::table insert) so nik is written
        // through SensitiveCast, matching how a real row reaches this table
        // after the 2026-12-25 security review.
        Merchant::create([
            'mid' => 'M999',
            'name' => 'Toko Sensitif',
            'status' => 'active',
            'nik' => '3171000000000001',
        ]);

        Livewire::test(ModuleTable::class, ['moduleKey' => 'merchant', 'bankCode' => 'demo', 'role' => 'admin'])
            ->assertSet('rows', function ($rows) {
                return $rows[0]['nik'] === '********' && $rows[0]['nik'] !== '3171000000000001';
            });
    }

    /**
     * Retrofit (Task 12): middleware route hanya membungkus request HTTP
     * pertama — interaksi Livewire berikutnya lewat endpoint internal yang
     * tidak dilindungi middleware itu, jadi ModuleTable harus memeriksa ulang
     * sendiri di mount().
     *
     * Catatan (ditemukan dari hasil test real di Herd): Livewire::test()
     * me-render komponen lewat pipeline View/Blade untuk render awal, dan
     * Illuminate\View\View membungkus SEMUA exception yang terlempar selama
     * rendering (termasuk yang terjadi di mount(), dipanggil sebagai
     * lifecycle hook sebelum render) menjadi Illuminate\View\ViewException.
     * ModuleAccessDeniedException yang sebenarnya tetap ada sebagai
     * getPrevious() dari ViewException itu — diperiksa di bawah supaya
     * jenis exception asli tetap terbukti benar, bukan cuma "exception apa
     * saja yang terlempar".
     */
    public function test_mount_denies_when_feature_inactive_even_though_component_can_be_mounted(): void
    {
        DB::table('tenant_feature_flags')->where('module_key', 'merchant')->delete();

        try {
            Livewire::test(ModuleTable::class, ['moduleKey' => 'merchant', 'bankCode' => 'demo', 'role' => 'admin']);
            $this->fail('Expected ModuleAccessDeniedException (wrapped in ViewException) to be thrown.');
        } catch (ViewException $e) {
            $this->assertInstanceOf(ModuleAccessDeniedException::class, $e->getPrevious());
        }
    }

    public function test_mount_denies_when_role_lacks_permission(): void
    {
        // Feature aktif (dari setUp()), tapi role 'teller' tidak punya baris
        // menu_permissions apa pun (hanya 'admin' yang di-seed di setUp()).
        try {
            Livewire::test(ModuleTable::class, ['moduleKey' => 'merchant', 'bankCode' => 'demo', 'role' => 'teller']);
            $this->fail('Expected ModuleAccessDeniedException (wrapped in ViewException) to be thrown.');
        } catch (ViewException $e) {
            $this->assertInstanceOf(ModuleAccessDeniedException::class, $e->getPrevious());
        }
    }

    public function test_mount_allows_when_both_checks_pass(): void
    {
        $this->seedMerchants(1);

        Livewire::test(ModuleTable::class, ['moduleKey' => 'merchant', 'bankCode' => 'demo', 'role' => 'admin'])
            ->assertSet('rows', fn ($rows) => count($rows) > 0);
    }

    public function test_mount_denial_due_to_inactive_feature_is_audited(): void
    {
        DB::table('tenant_feature_flags')->where('module_key', 'merchant')->delete();

        try {
            Livewire::test(ModuleTable::class, ['moduleKey' => 'merchant', 'bankCode' => 'demo', 'role' => 'admin']);
        } catch (ViewException) {
            // Audit write (lihat denyAccess()) sudah terjadi SEBELUM exception
            // dilempar, terlepas dari ViewException membungkusnya atau tidak.
        }

        $row = DB::table('audit_logs')->where('action', 'access_denied')->first();
        $this->assertNotNull($row);
        $after = json_decode($row->after, true);
        $this->assertSame('feature_inactive', $after['reason']);
    }

    public function test_mount_denial_due_to_missing_permission_is_audited(): void
    {
        try {
            Livewire::test(ModuleTable::class, ['moduleKey' => 'merchant', 'bankCode' => 'demo', 'role' => 'teller']);
        } catch (ViewException) {
        }

        $row = DB::table('audit_logs')->where('action', 'access_denied')->first();
        $this->assertNotNull($row);
        $after = json_decode($row->after, true);
        $this->assertSame('permission_denied', $after['reason']);
    }

    /**
     * Retrofit (Task 7): tidak ada helper activateFeature()/allowPermission()
     * di codebase ini — insert langsung ke tenant_feature_flags/
     * menu_permissions, pola sama persis dengan setUp() di atas untuk
     * 'merchant'. Semua test di bawah ini pakai moduleKey='device', yang
     * tidak di-seed oleh setUp() di atas.
     */
    private function activateDeviceFeature(): void
    {
        DB::table('tenant_feature_flags')->insert([
            'module_key' => 'device',
            'active' => true,
            'activated_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function allowDevicePermission(string $role, string $permissionKey): void
    {
        DB::table('menu_permissions')->insert([
            'bank_code' => 'demo',
            'role' => $role,
            'module_key' => $permissionKey,
            'allowed' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_filters_updated_event_narrows_the_list_and_resets_pagination(): void
    {
        $this->activateDeviceFeature();
        $this->allowDevicePermission('admin', 'device');
        $brandA = DeviceBrand::create(['name' => 'A']);
        $brandB = DeviceBrand::create(['name' => 'B']);
        Device::create(['serial_number' => 'SN300', 'imei' => 'IMEI300', 'device_brand_id' => $brandA->id]);
        Device::create(['serial_number' => 'SN301', 'imei' => 'IMEI301', 'device_brand_id' => $brandB->id]);

        Livewire::test(ModuleTable::class, ['moduleKey' => 'device', 'bankCode' => 'demo', 'role' => 'admin'])
            ->dispatch('module-table:filters-updated', filters: ['device_brand_id' => $brandA->id])
            ->assertSet('rows.0.serial_number', 'SN300')
            ->assertCount('rows', 1);
    }

    public function test_clearing_filters_returns_to_the_unfiltered_list(): void
    {
        $this->activateDeviceFeature();
        $this->allowDevicePermission('admin', 'device');
        $brandA = DeviceBrand::create(['name' => 'A']);
        Device::create(['serial_number' => 'SN302', 'imei' => 'IMEI302', 'device_brand_id' => $brandA->id]);
        Device::create(['serial_number' => 'SN303', 'imei' => 'IMEI303']);

        Livewire::test(ModuleTable::class, ['moduleKey' => 'device', 'bankCode' => 'demo', 'role' => 'admin'])
            ->dispatch('module-table:filters-updated', filters: ['device_brand_id' => $brandA->id])
            ->dispatch('module-table:filters-updated', filters: [])
            ->assertCount('rows', 2);
    }

    /**
     * Fix review finding I4 (lapis pertahanan kedua): "module-table:filters-updated"
     * adalah event Livewire biasa — apa pun bisa men-dispatch-nya dengan
     * nilai kosong, bukan cuma ModuleFilterBar (yang sudah membuangnya
     * sendiri). ModuleTable harus tetap membuang nilai kosong di sisinya
     * sendiri supaya tidak pernah menjalankan where('device_brand_id', '')
     * — yang akan mengecualikan SEMUA baris, bukan "tidak memfilter".
     */
    public function test_filters_updated_event_with_an_empty_value_is_treated_as_no_filter_at_all(): void
    {
        $this->activateDeviceFeature();
        $this->allowDevicePermission('admin', 'device');
        $brandA = DeviceBrand::create(['name' => 'A']);
        Device::create(['serial_number' => 'SN304', 'imei' => 'IMEI304', 'device_brand_id' => $brandA->id]);
        Device::create(['serial_number' => 'SN305', 'imei' => 'IMEI305']);

        Livewire::test(ModuleTable::class, ['moduleKey' => 'device', 'bankCode' => 'demo', 'role' => 'admin'])
            ->dispatch('module-table:filters-updated', filters: ['device_brand_id' => ''])
            ->assertCount('rows', 2);
    }

    /**
     * Fix review finding I6: middleware route hanya membungkus request HTTP
     * pertama (sama seperti catatan mount() di atas) — reviewer membuktikan
     * bahwa mencabut izin SETELAH komponen ter-mount tidak menghentikan
     * refresh() tetap memuat baris baru, karena ensureAccessible() hanya
     * pernah dipanggil sekali di mount() sebelum fix ini.
     */
    public function test_refresh_after_permission_is_revoked_mid_session_is_denied(): void
    {
        $component = Livewire::test(ModuleTable::class, ['moduleKey' => 'merchant', 'bankCode' => 'demo', 'role' => 'admin']);

        DB::table('menu_permissions')->where('bank_code', 'demo')->where('role', 'admin')->where('module_key', 'merchant')->delete();

        $this->expectException(ModuleAccessDeniedException::class);

        $component->call('refresh');
    }

    public function test_refresh_event_reloads_the_current_page(): void
    {
        $this->activateDeviceFeature();
        $this->allowDevicePermission('admin', 'device');
        Device::create(['serial_number' => 'SN304', 'imei' => 'IMEI304']);

        $component = Livewire::test(ModuleTable::class, ['moduleKey' => 'device', 'bankCode' => 'demo', 'role' => 'admin']);
        Device::create(['serial_number' => 'SN305', 'imei' => 'IMEI305']);
        $component->dispatch('module-table:refresh')->assertCount('rows', 2);
    }

    public function test_custom_action_runs_through_custom_action_service(): void
    {
        $this->activateDeviceFeature();
        $this->allowDevicePermission('admin', 'device');
        $this->allowDevicePermission('admin', 'device.unlink_device');
        $device = Device::create(['serial_number' => 'SN306', 'imei' => 'IMEI306', 'merchant_mid' => 'MID306']);

        Livewire::test(ModuleTable::class, ['moduleKey' => 'device', 'bankCode' => 'demo', 'role' => 'admin'])
            ->call('runCustomAction', 'unlink_device', $device->id);

        $this->assertNull($device->fresh()->merchant_mid);
    }

    public function test_custom_action_button_is_hidden_for_a_role_without_its_permission(): void
    {
        $this->activateDeviceFeature();
        $this->allowDevicePermission('teller', 'device');
        // Sengaja TIDAK meng-allow 'device.unlink_device' untuk 'teller'.
        Device::create(['serial_number' => 'SN307', 'imei' => 'IMEI307']);

        Livewire::test(ModuleTable::class, ['moduleKey' => 'device', 'bankCode' => 'demo', 'role' => 'teller'])
            ->assertViewHas('customActions', fn ($actions) => ! array_key_exists('unlink_device', $actions));
    }

    public function test_custom_action_is_still_rejected_server_side_even_if_called_directly_without_permission(): void
    {
        $this->activateDeviceFeature();
        $this->allowDevicePermission('teller', 'device');
        $device = Device::create(['serial_number' => 'SN308', 'imei' => 'IMEI308']);

        $this->expectException(CustomActionNotAllowedException::class);

        Livewire::test(ModuleTable::class, ['moduleKey' => 'device', 'bankCode' => 'demo', 'role' => 'teller'])
            ->call('runCustomAction', 'unlink_device', $device->id);
    }

    /**
     * 2026-12-26 audit finding: runCustomAction() called CustomActionService
     * (which only checks the custom action's OWN permission key, by design --
     * see its docblock) and only re-checked the base module's feature-gate/
     * permission afterwards, inside loadPage(). That means a menu_permissions
     * row granting just the custom-action key -- without the base module
     * permission, or with the base feature flag outright deactivated -- let
     * the action run anyway, server-side, via a direct Livewire call.
     * ensureAccessible() must run before the action executes, not only
     * afterwards as a side effect of reloading the page.
     *
     * Every REAL custom action in this codebase (unlink_device, block,
     * reset_password, reset_status) happens to route its write through
     * CrudActionService::update(), which independently re-checks the base
     * module's own accessibility before writing -- so proving this fix with
     * unlink_device would pass even without it, verified by testing the
     * unfixed code directly: the DB mutation is already blocked by that
     * second, unrelated gate, which would make the test meaningless as a
     * regression guard. ProbeModule below defines a handler with a directly
     * observable side effect that does NOT go through CrudActionService, to
     * isolate exactly what runCustomAction() itself is responsible for
     * guarding -- the gap CustomActionService::run()'s own docblock says it
     * deliberately leaves to its caller.
     */
    public function test_custom_action_is_rejected_when_the_base_module_feature_is_deactivated_mid_session(): void
    {
        app(\CoreBank\Master\Modules\Registry::class)->register('probe', ProbeModule::class);
        DB::table('tenant_feature_flags')->insert([
            'module_key' => 'probe', 'active' => true, 'activated_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('menu_permissions')->insert([
            ['bank_code' => 'demo', 'role' => 'admin', 'module_key' => 'probe', 'allowed' => true, 'created_at' => now(), 'updated_at' => now()],
            ['bank_code' => 'demo', 'role' => 'admin', 'module_key' => 'probe.touch', 'allowed' => true, 'created_at' => now(), 'updated_at' => now()],
        ]);
        ProbeModule::$touched = false;

        // mount() succeeds first (base permission/feature both fine at this
        // point) -- matching test_refresh_after_permission_is_revoked_mid_
        // session_is_denied's pattern, since ensureAccessible() already runs
        // during the FIRST loadPage() call in mount(), so an inactive
        // feature/missing permission at mount time would throw there, not
        // inside runCustomAction() -- the bug this test targets is specific
        // to access revoked AFTER a successful mount.
        $component = Livewire::test(ModuleTable::class, ['moduleKey' => 'probe', 'bankCode' => 'demo', 'role' => 'admin']);

        // The 'probe' feature is deactivated mid-session, but the custom
        // action's own permission key is still granted (e.g. stale
        // menu_permissions row, or an admin only remembered to flip the
        // feature flag).
        DB::table('tenant_feature_flags')->where('module_key', 'probe')->update(['active' => false]);

        $this->expectException(ModuleAccessDeniedException::class);

        try {
            $component->call('runCustomAction', 'touch', 1);
        } finally {
            $this->assertFalse(ProbeModule::$touched, 'the handler must not have run');
        }
    }

    public function test_custom_action_is_rejected_when_the_base_module_permission_is_revoked_mid_session(): void
    {
        app(\CoreBank\Master\Modules\Registry::class)->register('probe', ProbeModule::class);
        DB::table('tenant_feature_flags')->insert([
            'module_key' => 'probe', 'active' => true, 'activated_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('menu_permissions')->insert([
            ['bank_code' => 'demo', 'role' => 'admin', 'module_key' => 'probe', 'allowed' => true, 'created_at' => now(), 'updated_at' => now()],
            ['bank_code' => 'demo', 'role' => 'admin', 'module_key' => 'probe.touch', 'allowed' => true, 'created_at' => now(), 'updated_at' => now()],
        ]);
        ProbeModule::$touched = false;

        $component = Livewire::test(ModuleTable::class, ['moduleKey' => 'probe', 'bankCode' => 'demo', 'role' => 'admin']);

        // The base 'probe' permission is revoked mid-session -- only the
        // custom action's own permission key is left granted.
        DB::table('menu_permissions')->where('bank_code', 'demo')->where('role', 'admin')->where('module_key', 'probe')->delete();

        $this->expectException(ModuleAccessDeniedException::class);

        try {
            $component->call('runCustomAction', 'touch', 1);
        } finally {
            $this->assertFalse(ProbeModule::$touched, 'the handler must not have run');
        }
    }

    /**
     * Regresi (ledger ruling, temuan reviewer akhir C4): sebelum fix, markup
     * tombol Edit adalah "$dispatch('module-form:open-edit', id: 1, row:
     * {...})" — TANPA kurung kurawal pembungkus di sekitar argumen kedua,
     * JavaScript tidak valid (missing ")" after argument list), jadi tombol
     * Edit di browser nyata tidak pernah bisa diklik sama sekali walau test
     * lain yang memanggil openEdit() langsung tetap lulus. Test ini memeriksa
     * markup yang DIRENDER, bukan hanya method-nya.
     */
    public function test_edit_button_dispatches_a_syntactically_valid_object_literal(): void
    {
        $this->activateDeviceFeature();
        $this->allowDevicePermission('admin', 'device');
        Device::create(['serial_number' => 'SN309', 'imei' => 'IMEI309']);

        $html = Livewire::test(ModuleTable::class, ['moduleKey' => 'device', 'bankCode' => 'demo', 'role' => 'admin'])->html();

        $this->assertMatchesRegularExpression(
            "/\\\$dispatch\\('module-form:open-edit',\\s*\\{.*?\\}\\s*\\)/s",
            $html,
        );
    }
}

/**
 * Test-only fixture for the runCustomAction()/ensureAccessible() ordering
 * tests above. Extends DeviceModule (so every ModuleContract method it
 * doesn't override is already correctly implemented) but replaces
 * customActions() with a single 'touch' action whose handler sets a static
 * flag directly -- deliberately NOT routed through CrudActionService -- so
 * the test can observe whether the handler ran without that second,
 * unrelated gate masking the result.
 */
class ProbeModule extends \CoreBank\Master\Modules\Base\DeviceModule
{
    public static bool $touched = false;

    public function key(): string
    {
        return 'probe';
    }

    public function customActions(): array
    {
        return [
            'touch' => [
                'label' => 'Touch',
                'permission' => 'probe.touch',
                'handler' => function (int|string $id, string $bankCode, string $role): void {
                    self::$touched = true;
                },
            ],
        ];
    }
}
