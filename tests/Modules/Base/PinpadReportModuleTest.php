<?php

namespace CoreBank\Master\Tests\Modules\Base;

use CoreBank\Master\Http\Livewire\ModuleTable;
use CoreBank\Master\Modules\Base\Models\PinTransaction;
use CoreBank\Master\Modules\Base\Models\Service;
use CoreBank\Master\Modules\Base\PinpadReportModule;
use CoreBank\Master\Tests\TestCase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

class PinpadReportModuleTest extends TestCase
{
    public function test_declares_key_and_no_write_actions(): void
    {
        $module = new PinpadReportModule();

        $this->assertSame('laporan_pinpad', $module->key());
        $this->assertSame(
            ['create' => false, 'update' => false, 'delete' => false, 'export' => false, 'import' => false],
            $module->actions(),
        );
        $this->assertSame([], $module->formFields());
    }

    public function test_joins_merchant_device_and_service_by_tid_and_mid(): void
    {
        Service::create(['service_id' => 'SVC-1', 'service_name' => 'Cek Saldo']);
        DB::table('merchants')->insert([
            'mid' => 'MID-1', 'name' => 'Toko A', 'status' => 'active',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('devices')->insert([
            'serial_number' => 'SN-001', 'imei' => '123456789012345', 'terminal_id' => 'TID-1',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        PinTransaction::create([
            'transaction_id' => 'PIN-1', 'mid' => 'MID-1', 'tid' => 'TID-1',
            'card_type' => 'Debit', 'card_no' => '1234567890', 'rrn' => 'RRN-1',
            'trace_no' => '000001', 'service_id' => 'SVC-1',
            'transaction_time' => now(), 'transaction_status_id' => 0,
        ]);

        $row = (new PinpadReportModule())->baseQuery()->first();

        $this->assertSame('Toko A', $row->merchant_nm);
        $this->assertSame('SN-001', $row->sn);
        $this->assertSame('Cek Saldo', $row->service_name);
        $this->assertSame('RRN-1', $row->rrn);
    }

    public function test_row_carries_real_primary_key_as_id(): void
    {
        $pt = PinTransaction::create([
            'transaction_id' => 'PIN-1', 'transaction_time' => now(), 'transaction_status_id' => 0,
        ]);

        $row = (new PinpadReportModule())->baseQuery()->first();

        $this->assertSame($pt->id, $row->id);
    }

    /**
     * 2026-12-26 audit finding: PinTransaction had no sensitiveKeys() at
     * all, so card_no -- a real card number, labeled "Nomor Kartu" and
     * exposed as a raw output column by this exact module -- went out
     * fully unmasked to the live UI table (PinpadReportModule disables the
     * 'export' action, so ModuleTable -- not ExportService -- is the only
     * path these rows actually reach a user through; confirmed it's the
     * same Livewire::component('master::livewire.module-table', ...)
     * registration every module, report or CRUD, renders through).
     * Proven end-to-end here, the same way the nik/account_number masking
     * gap was proven in ModuleTableTest, not just at the sensitiveKeys()
     * registration level.
     */
    public function test_rendered_rows_mask_the_card_number(): void
    {
        DB::table('tenant_feature_flags')->insert([
            'module_key' => 'laporan_pinpad', 'active' => true, 'activated_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('menu_permissions')->insert([
            'bank_code' => 'demo', 'role' => 'admin', 'module_key' => 'laporan_pinpad',
            'allowed' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        PinTransaction::create([
            'transaction_id' => 'PIN-9', 'card_no' => '6276531234567890',
            'transaction_time' => now(), 'transaction_status_id' => 0,
        ]);

        Livewire::test(ModuleTable::class, ['moduleKey' => 'laporan_pinpad', 'bankCode' => 'demo', 'role' => 'admin'])
            ->assertSet('rows', function ($rows) {
                return $rows[0]['card_no'] === '********' && $rows[0]['card_no'] !== '6276531234567890';
            });
    }
}
