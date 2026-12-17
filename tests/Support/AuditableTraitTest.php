<?php

namespace CoreBank\Master\Tests\Support;

use CoreBank\Master\Modules\Base\MerchantModule;
use CoreBank\Master\Modules\Support\ColumnOverrideResolver;
use CoreBank\Master\Services\CrudActionService;
use CoreBank\Master\Tests\Fixtures\AuditableMerchant;
use CoreBank\Master\Tests\TestCase;
use Illuminate\Support\Facades\DB;

class AuditableTraitTest extends TestCase
{
    public function test_create_records_full_after_snapshot(): void
    {
        $merchant = AuditableMerchant::create([
            'mid' => 'M900',
            'name' => 'Toko Baru',
            'status' => 'active',
        ]);

        $row = DB::table('audit_logs')->where('action', 'created')->first();

        $this->assertNotNull($row);
        $this->assertSame(AuditableMerchant::class, $row->entity_type);
        $this->assertSame((string) $merchant->id, $row->entity_id);
        $this->assertSame([], json_decode($row->before, true));

        $after = json_decode($row->after, true);
        $this->assertSame('M900', $after['mid']);
        $this->assertSame('Toko Baru', $after['name']);
        $this->assertSame('active', $after['status']);
    }

    public function test_update_records_only_changed_fields(): void
    {
        $merchant = AuditableMerchant::create([
            'mid' => 'M901',
            'name' => 'Toko Lama',
            'status' => 'active',
        ]);

        $merchant->update(['name' => 'Toko Baru']);

        $row = DB::table('audit_logs')->where('action', 'updated')->first();

        $this->assertNotNull($row);
        $this->assertSame(['name' => 'Toko Lama'], json_decode($row->before, true));
        $this->assertSame(['name' => 'Toko Baru'], json_decode($row->after, true));
    }

    public function test_delete_records_full_before_snapshot(): void
    {
        $merchant = AuditableMerchant::create([
            'mid' => 'M902',
            'name' => 'Toko Hapus',
            'status' => 'active',
        ]);

        $merchant->delete();

        $row = DB::table('audit_logs')->where('action', 'deleted')->first();

        $this->assertNotNull($row);
        $this->assertSame([], json_decode($row->after, true));
        $before = json_decode($row->before, true);
        $this->assertSame('Toko Hapus', $before['name']);
    }

    public function test_crud_action_service_create_is_audited(): void
    {
        // Retrofit (Task 12): CrudActionService::create() sekarang memeriksa
        // feature gate + menu permission SEBELUM menyentuh model sama sekali —
        // baris ini bukan bagian dari yang diuji test ini (audit trail),
        // cuma prasyarat supaya request sampai ke titik yang diuji.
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

        (new CrudActionService())->create(
            new MerchantModule(),
            ['mid' => 'M903', 'name' => 'Toko', 'status' => 'active'],
            'demo',
            'admin',
        );

        $this->assertDatabaseHas('audit_logs', ['action' => 'created']);
    }

    public function test_column_override_removal_does_not_affect_audit_snapshot(): void
    {
        $base = new MerchantModule();
        $columns = (new ColumnOverrideResolver())->resolve($base->columns(), ['remove' => ['status']]);
        $this->assertNotContains('status', array_column($columns, 'key'));

        AuditableMerchant::create([
            'mid' => 'M904',
            'name' => 'Toko',
            'status' => 'active',
        ]);

        $row = DB::table('audit_logs')->where('action', 'created')->first();
        $after = json_decode($row->after, true);
        $this->assertArrayHasKey('status', $after);
    }
}
