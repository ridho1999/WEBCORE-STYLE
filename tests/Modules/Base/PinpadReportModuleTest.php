<?php

namespace CoreBank\Master\Tests\Modules\Base;

use CoreBank\Master\Modules\Base\Models\PinTransaction;
use CoreBank\Master\Modules\Base\Models\Service;
use CoreBank\Master\Modules\Base\PinpadReportModule;
use CoreBank\Master\Tests\TestCase;
use Illuminate\Support\Facades\DB;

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
}
