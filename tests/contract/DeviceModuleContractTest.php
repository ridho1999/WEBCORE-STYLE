<?php

namespace CoreBank\Master\Tests\Contract;

use CoreBank\Master\Modules\Base\Models\Device;
use CoreBank\Master\Services\SessionGuardService;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\DB;

/**
 * Mirip MerchantModuleContractTest::test_end_to_end_request_*, tapi untuk
 * modul kedua (device) — membuktikan route produksi /modules/{key} (Task 8)
 * benar-benar generik per key terdaftar di Registry, bukan cuma bekerja
 * untuk 'merchant'.
 */
class DeviceModuleContractTest extends ModuleContractTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        DB::table('tenant_feature_flags')->insert([
            'module_key' => 'device',
            'active' => true,
            'activated_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('menu_permissions')->insert([
            'bank_code' => 'demo',
            'role' => 'admin',
            'module_key' => 'device',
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

        // Sama seperti MerchantModuleContractTest::actingAsRole() — tanpa claim()
        // ini, EnforceSingleSession akan ter-419 duluan sebelum sempat menguji
        // module.feature/module.permission.
        app(SessionGuardService::class)->claim('demo', $id);
    }

    public function test_end_to_end_request_succeeds_for_a_permitted_role(): void
    {
        $this->actingAsRole('admin');

        $this->get('/modules/device')->assertOk();
    }

    public function test_end_to_end_request_blocked_when_feature_inactive_even_if_permitted(): void
    {
        // menu_permissions allowed=true tetap ada dari setUp(), TAPI
        // tenant_feature_flags dihapus di sini — sama seperti padanannya di
        // MerchantModuleContractTest.
        DB::table('tenant_feature_flags')->where('module_key', 'device')->delete();

        $this->actingAsRole('admin');

        $this->get('/modules/device')->assertForbidden();
    }

    /**
     * Regresi (temuan reviewer akhir C2): GET halaman produksi nyata, lalu
     * KIRIM ULANG snapshot Livewire yang sungguhan ke endpoint update
     * sungguhan (bukan Livewire::test(), yang menyamarkan bug ini karena ia
     * me-resolve komponen langsung lewat FQCN tanpa pernah lewat siklus
     * snapshot/update HTTP nyata). Sebelum alias terdaftar di
     * MasterServiceProvider::boot(), request ini gagal dengan
     * ComponentNotFoundException di SETIAP interaksi setelah render pertama.
     */
    public function test_real_livewire_update_roundtrip_succeeds_after_a_real_page_load(): void
    {
        $this->actingAsRole('admin');

        $page = $this->get('/modules/device');
        $page->assertOk();

        $html = $page->getContent();
        preg_match('/wire:snapshot="([^"]+)"/', $html, $m);
        $this->assertNotEmpty($m, 'no wire:snapshot found in rendered page');

        $snapshotJson = html_entity_decode($m[1], ENT_QUOTES);

        $response = $this->postJson('/livewire/update', [
            'components' => [[
                'snapshot' => $snapshotJson,
                'updates' => [],
                'calls' => [['path' => '', 'method' => 'clearFilters', 'params' => []]],
            ]],
        ], ['X-Livewire' => true]);

        $response->assertOk();
    }

    /**
     * Regresi (temuan reviewer akhir C3, privilege escalation): moduleKey/
     * bankCode/role adalah properti publik Livewire — tanpa #[Locked],
     * klien bisa mengirim payload "updates" yang menimpa $role SEBELUM
     * runCustomAction() dieksekusi (urutan nyata siklus update Livewire:
     * properti diperbarui dulu, baru method dipanggil), melewati
     * pengecekan izin server-side sepenuhnya. Reviewer membuktikan ini
     * dengan mounting sebagai 'teller' (tanpa device.unlink_device),
     * mengirim {role: 'admin'}, lalu memanggil runCustomAction —
     * berhasil unlink device yang semestinya ditolak.
     */
    public function test_a_role_without_permission_cannot_escalate_via_the_livewire_update_payload_to_run_a_custom_action(): void
    {
        $device = Device::create(['serial_number' => 'SNX1', 'imei' => 'IMEIX1', 'merchant_mid' => 'MIDX1']);

        DB::table('menu_permissions')->insert([
            ['bank_code' => 'demo', 'role' => 'teller', 'module_key' => 'device', 'allowed' => true, 'created_at' => now(), 'updated_at' => now()],
            ['bank_code' => 'demo', 'role' => 'admin', 'module_key' => 'device.unlink_device', 'allowed' => true, 'created_at' => now(), 'updated_at' => now()],
        ]);

        $this->actingAsRole('teller');

        $page = $this->get('/modules/device');
        $page->assertOk();

        $html = $page->getContent();
        preg_match_all('/wire:snapshot="([^"]+)"/', $html, $m);
        $this->assertNotEmpty($m[1] ?? null, 'no wire:snapshot found in rendered page');

        // Urutan render di module-page.blade.php: filter-bar, table, form —
        // snapshot kedua adalah ModuleTable.
        $tableSnapshotJson = html_entity_decode($m[1][1], ENT_QUOTES);
        $decoded = json_decode($tableSnapshotJson, true);
        $this->assertSame('teller', $decoded['data']['role'] ?? null, 'sanity: snapshot role should start as teller');

        $this->postJson('/livewire/update', [
            'components' => [[
                'snapshot' => $tableSnapshotJson,
                'updates' => ['role' => 'admin'],
                'calls' => [['path' => '', 'method' => 'runCustomAction', 'params' => ['unlink_device', $device->id]]],
            ]],
        ], ['X-Livewire' => true]);

        $device->refresh();
        $this->assertSame(
            'MIDX1',
            $device->merchant_mid,
            'privilege escalation: device was unlinked despite teller lacking permission'
        );
    }
}
