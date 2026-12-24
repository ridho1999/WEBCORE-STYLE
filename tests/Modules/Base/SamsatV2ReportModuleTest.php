<?php

namespace CoreBank\Master\Tests\Modules\Base;

use CoreBank\Master\Modules\Base\Models\Service;
use CoreBank\Master\Modules\Base\Models\TransferTransaction;
use CoreBank\Master\Modules\Base\SamsatV2ReportModule;
use CoreBank\Master\Tests\TestCase;

class SamsatV2ReportModuleTest extends TestCase
{
    public function test_declares_key_and_no_write_actions(): void
    {
        $module = new SamsatV2ReportModule();

        $this->assertSame('laporan_samsat_v2', $module->key());
        $this->assertSame(
            ['create' => false, 'update' => false, 'delete' => false, 'export' => false, 'import' => false],
            $module->actions(),
        );
        $this->assertSame([], $module->formFields());
    }

    public function test_only_includes_service_800555(): void
    {
        Service::create(['service_id' => '800555', 'service_name' => 'Samsat V2']);
        Service::create(['service_id' => '800001', 'service_name' => 'Debit']);

        TransferTransaction::create([
            'transaction_id' => 'TT-1', 'service_id' => '800555', 'amount' => 10000,
            'transaction_time' => now(), 'transaction_status_id' => 0,
        ]);
        TransferTransaction::create([
            'transaction_id' => 'TT-2', 'service_id' => '800001', 'amount' => 20000,
            'transaction_time' => now(), 'transaction_status_id' => 0,
        ]);

        $rows = (new SamsatV2ReportModule())->baseQuery()->get();

        $this->assertCount(1, $rows);
        $this->assertSame('Samsat V2', $rows->first()->service_name);
    }
}
