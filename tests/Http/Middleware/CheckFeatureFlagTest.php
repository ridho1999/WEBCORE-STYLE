<?php

namespace CoreBank\Master\Tests\Http\Middleware;

use CoreBank\Master\Http\Middleware\CheckFeatureFlag;
use CoreBank\Master\Modules\FeatureGate;
use CoreBank\Master\Tests\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

class CheckFeatureFlagTest extends TestCase
{
    /**
     * Beda dengan CheckModuleFeatureGate (yang mensyaratkan $moduleKey
     * terdaftar di Registry -- lihat Registry::isAccessible()),
     * CheckFeatureFlag dipakai untuk fitur yang BUKAN ModuleContract (mis.
     * dashboard Samsat yang datanya berbentuk pivot/ledger, bukan baris
     * datar) -- jadi di sini cukup definisikan route ad-hoc, bukan route
     * /modules/{key} yang sudah ada.
     */
    protected function setUp(): void
    {
        parent::setUp();

        Route::middleware(['web', 'feature.flag:samsat_rekonsiliasi_dana'])
            ->get('/__test/samsat-feature-flag', fn () => 'ok');
    }

    public function test_blocks_when_feature_inactive(): void
    {
        $response = $this->get('/__test/samsat-feature-flag');

        $response->assertForbidden();
    }

    public function test_allows_when_feature_active(): void
    {
        DB::table('tenant_feature_flags')->insert([
            'module_key' => 'samsat_rekonsiliasi_dana',
            'active' => true,
            'activated_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->get('/__test/samsat-feature-flag');

        $response->assertOk();
    }

    public function test_denied_request_is_audited(): void
    {
        $response = $this->get('/__test/samsat-feature-flag');

        $response->assertForbidden();

        $row = DB::table('audit_logs')->where('action', 'access_denied')->first();

        $this->assertNotNull($row);
        $after = json_decode($row->after, true);
        $this->assertSame('feature_inactive', $after['reason']);
    }

    public function test_is_registry_independent(): void
    {
        // $moduleKey ini sengaja TIDAK PERNAH didaftarkan ke Registry --
        // kalau CheckFeatureFlag diam-diam bergantung ke Registry (seperti
        // CheckModuleFeatureGate), test ini akan gagal dengan cara yang
        // berbeda (exception Registry, bukan assertForbidden/assertOk biasa).
        DB::table('tenant_feature_flags')->insert([
            'module_key' => 'samsat_rekonsiliasi_dana',
            'active' => true,
            'activated_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->assertTrue(app(FeatureGate::class)->isActive('samsat_rekonsiliasi_dana'));

        $response = $this->get('/__test/samsat-feature-flag');

        $response->assertOk();
    }
}
