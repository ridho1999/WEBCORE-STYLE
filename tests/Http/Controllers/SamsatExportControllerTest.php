<?php

namespace CoreBank\Master\Tests\Http\Controllers;

use CoreBank\Master\Services\SessionGuardService;
use CoreBank\Master\Tests\TestCase;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\DB;

class SamsatExportControllerTest extends TestCase
{
    private function actingAsRole(string $role, int|string $id = 1, ?int $instanceReceiverId = null): void
    {
        $user = new class($id, $role, $instanceReceiverId) implements Authenticatable
        {
            public function __construct(
                public int|string $id,
                public string $role,
                public ?int $instance_receiver_id,
            ) {}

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

    private function activateFeature(string $moduleKey): void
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
            'role' => 'admin',
            'module_key' => $moduleKey,
            'allowed' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_fund_remittance_page_blocks_when_feature_inactive(): void
    {
        $this->actingAsRole('admin');

        $response = $this->get('/samsat/rekonsiliasi-dana');

        $response->assertForbidden();
    }

    public function test_fund_remittance_page_renders_when_allowed(): void
    {
        $this->activateFeature('samsat_rekonsiliasi_dana');
        $this->actingAsRole('admin');

        $response = $this->get('/samsat/rekonsiliasi-dana');

        $response->assertOk();
    }

    public function test_fund_remittance_export_streams_csv(): void
    {
        $this->activateFeature('samsat_rekonsiliasi_dana');
        $this->actingAsRole('admin');

        $response = $this->get('/samsat/rekonsiliasi-dana/export/summary?startDate=2026-01-01&endDate=2026-01-31');

        $response->assertOk();
        $response->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
    }

    public function test_fund_remittance_export_blocks_when_permission_denied(): void
    {
        $this->activateFeature('samsat_rekonsiliasi_dana');
        DB::table('menu_permissions')->where('module_key', 'samsat_rekonsiliasi_dana')->delete();
        $this->actingAsRole('admin');

        $response = $this->get('/samsat/rekonsiliasi-dana/export/summary?startDate=2026-01-01&endDate=2026-01-31');

        $response->assertForbidden();
    }

    public function test_slip_deposit_page_renders_when_allowed(): void
    {
        $this->activateFeature('samsat_slip_deposit');
        $this->actingAsRole('admin');

        $response = $this->get('/samsat/slip-deposit');

        $response->assertOk();
    }

    public function test_slip_deposit_export_returns_403_when_context_unresolvable(): void
    {
        $this->activateFeature('samsat_slip_deposit');

        DB::table('reff_instansi_receiver')->insert([
            'id' => 1,
            'instansi_receiver_name' => 'Bapenda Kapuas',
            'account_receiver' => 'Bapenda Kapuas',
            'account_no' => '123',
            'group' => 'kabkota',
            'kota_id' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAsRole('admin', 1, 1);

        $response = $this->get('/samsat/slip-deposit/export/kategori?startDate=2026-01-01&endDate=2026-01-31');

        $response->assertForbidden();
    }

    public function test_slip_deposit_export_streams_csv_for_full_access_user(): void
    {
        $this->activateFeature('samsat_slip_deposit');
        $this->actingAsRole('admin');

        $response = $this->get('/samsat/slip-deposit/export/kategori?startDate=2026-01-01&endDate=2026-01-31');

        $response->assertOk();
        $response->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
    }
}
