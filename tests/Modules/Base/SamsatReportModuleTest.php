<?php

namespace CoreBank\Master\Tests\Modules\Base;

use CoreBank\Master\Modules\Base\SamsatReportModule;
use CoreBank\Master\Tests\TestCase;
use Illuminate\Support\Facades\DB;

class SamsatReportModuleTest extends TestCase
{
    public function test_declares_key_and_no_write_actions(): void
    {
        $module = new SamsatReportModule();

        $this->assertSame('laporan_samsat', $module->key());
        $this->assertSame(
            ['create' => false, 'update' => false, 'delete' => false, 'export' => false, 'import' => false],
            $module->actions(),
        );
    }

    public function test_status_is_berhasil_when_synced_and_tertunda_when_not(): void
    {
        DB::table('merchants')->insert([
            'mid' => 'MID-1', 'name' => 'Loket Samsat A', 'status' => 'active',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        DB::table('tax_transaction')->insert([
            ['transaction_id' => 'TX-1', 'mid' => 'MID-1', 'transaction_status_id' => 0,
                'kalteng_sync_status' => 0, 'transaction_time' => now(),
                'samsat_pokok_pkb' => 100000, 'samsat_jml_bayar' => 100000,
                'created_at' => now(), 'updated_at' => now()],
            ['transaction_id' => 'TX-2', 'mid' => 'MID-1', 'transaction_status_id' => 0,
                'kalteng_sync_status' => 1, 'transaction_time' => now(),
                'samsat_pokok_pkb' => 0, 'samsat_jml_bayar' => 0,
                'created_at' => now(), 'updated_at' => now()],
        ]);

        $rows = (new SamsatReportModule())->baseQuery()->orderBy('tax_transaction.id')->get();

        $this->assertSame('BERHASIL', $rows[0]->status);
        $this->assertSame(100000.0, (float) $rows[0]->samsat_pokok_pkb);
        $this->assertSame('TERTUNDA', $rows[1]->status);
    }
}
