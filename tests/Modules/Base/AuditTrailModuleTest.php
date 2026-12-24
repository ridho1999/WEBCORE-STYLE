<?php

namespace CoreBank\Master\Tests\Modules\Base;

use CoreBank\Master\Modules\Base\AuditTrailModule;
use CoreBank\Master\Modules\Base\Models\AuditLog;
use CoreBank\Master\Modules\Base\Models\User;
use CoreBank\Master\Tests\TestCase;
use Illuminate\Support\Facades\DB;

class AuditTrailModuleTest extends TestCase
{
    public function test_declares_key_columns_and_slots(): void
    {
        $module = new AuditTrailModule();

        $this->assertSame('audit_trail', $module->key());
        $this->assertSame(
            ['actor_name', 'action', 'entity_type', 'entity_id', 'before', 'after', 'created_at'],
            array_column($module->columns(), 'key'),
        );
        $this->assertSame(['header_actions', 'extra_columns', 'extra_filters'], array_keys($module->slots()));
    }

    public function test_base_query_targets_audit_logs_table(): void
    {
        $this->assertSame('audit_logs', (new AuditTrailModule())->baseQuery()->getModel()->getTable());
    }

    public function test_declares_no_write_actions_and_no_form_fields(): void
    {
        $module = new AuditTrailModule();

        $this->assertSame(
            ['create' => false, 'update' => false, 'delete' => false, 'export' => false, 'import' => false],
            $module->actions(),
        );
        $this->assertSame([], $module->formFields());
    }

    public function test_declares_filters(): void
    {
        $this->assertSame(['entity_type', 'actor'], array_column((new AuditTrailModule())->filters(), 'key'));
    }

    public function test_rows_are_ordered_newest_first(): void
    {
        DB::table('audit_logs')->insert([
            'action' => 'created',
            'entity_type' => 'Merchant',
            'entity_id' => '1',
            'actor' => 'system',
            'before' => '[]',
            'after' => '{"name":"Toko A"}',
            'created_at' => now()->subMinute(),
        ]);
        DB::table('audit_logs')->insert([
            'action' => 'updated',
            'entity_type' => 'Merchant',
            'entity_id' => '1',
            'actor' => 'system',
            'before' => '{"name":"Toko A"}',
            'after' => '{"name":"Toko B"}',
            'created_at' => now(),
        ]);

        $actions = (new AuditTrailModule())->baseQuery()->pluck('action')->all();

        $this->assertSame(['updated', 'created'], $actions);
    }

    public function test_actor_name_resolves_known_user_id_to_username(): void
    {
        $user = User::create([
            'username' => 'budi',
            'email' => 'budi@example.test',
            'full_name' => 'Budi',
            'password' => 'secret',
        ]);

        DB::table('audit_logs')->insert([
            'action' => 'created',
            'entity_type' => 'Merchant',
            'entity_id' => '1',
            'actor' => (string) $user->id,
            'before' => '[]',
            'after' => '{}',
            'created_at' => now(),
        ]);

        // User::create() di atas sendiri sudah memicu Auditable (User memakai
        // trait itu) dan menulis satu baris audit_logs dengan actor='system'
        // untuk entity_type User — jadi query di sini difilter ke entity_type
        // Merchant supaya memang mengambil baris yang baru saja di-insert
        // manual di atas, bukan baris otomatis dari pembuatan User itu sendiri.
        $row = AuditLog::query()->where('entity_type', 'Merchant')->first();

        $this->assertSame('budi', $row->actor_name);
    }

    public function test_actor_name_falls_back_to_system_label(): void
    {
        DB::table('audit_logs')->insert([
            'action' => 'created',
            'entity_type' => 'Merchant',
            'entity_id' => '1',
            'actor' => 'system',
            'before' => '[]',
            'after' => '{}',
            'created_at' => now(),
        ]);

        $row = AuditLog::query()->first();

        $this->assertSame('System', $row->actor_name);
    }
}
