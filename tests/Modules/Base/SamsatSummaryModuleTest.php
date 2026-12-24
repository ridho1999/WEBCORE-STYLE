<?php

namespace CoreBank\Master\Tests\Modules\Base;

use CoreBank\Master\Modules\Base\SamsatSummaryModule;
use CoreBank\Master\Tests\TestCase;
use Illuminate\Support\Facades\DB;

class SamsatSummaryModuleTest extends TestCase
{
    public function test_declares_key_and_no_write_actions(): void
    {
        $module = new SamsatSummaryModule();

        $this->assertSame('summary_samsat', $module->key());
        $this->assertSame(
            ['create' => false, 'update' => false, 'delete' => false, 'export' => false, 'import' => false],
            $module->actions(),
        );
    }

    public function test_sums_denda_bayar_and_computes_status_breakdown_percentage(): void
    {
        DB::table('merchants')->insert([
            'mid' => 'MID-1', 'name' => 'Loket Samsat A', 'status' => 'active',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        DB::table('tax_transaction')->insert([
            ['transaction_id' => 'TX-1', 'mid' => 'MID-1', 'transaction_status_id' => 0,
                'kalteng_sync_status' => 0, 'samsat_jml_denda' => 1000, 'samsat_jml_bayar' => 100000,
                'transaction_time' => now(), 'created_at' => now(), 'updated_at' => now()],
            ['transaction_id' => 'TX-2', 'mid' => 'MID-1', 'transaction_status_id' => 0,
                'kalteng_sync_status' => 1, 'samsat_jml_denda' => 2000, 'samsat_jml_bayar' => 200000,
                'transaction_time' => now(), 'created_at' => now(), 'updated_at' => now()],
            ['transaction_id' => 'TX-3', 'mid' => 'MID-1', 'transaction_status_id' => 1,
                'kalteng_sync_status' => 0, 'samsat_jml_denda' => 0, 'samsat_jml_bayar' => 0,
                'transaction_time' => now(), 'created_at' => now(), 'updated_at' => now()],
            ['transaction_id' => 'TX-4', 'mid' => 'MID-1', 'transaction_status_id' => 4,
                'kalteng_sync_status' => 0, 'samsat_jml_denda' => 0, 'samsat_jml_bayar' => 0,
                'transaction_time' => now(), 'created_at' => now(), 'updated_at' => now()],
        ]);

        $row = (new SamsatSummaryModule())->baseQuery()->first();

        $this->assertSame(4, (int) $row->jumlah_transaksi);
        $this->assertSame(3000.0, (float) $row->samsat_jml_denda);
        $this->assertSame(300000.0, (float) $row->samsat_jml_bayar);
        $this->assertEqualsWithDelta(25.0, (float) $row->transaksi_berhasil, 0.01);
        $this->assertEqualsWithDelta(25.0, (float) $row->transaksi_pending, 0.01);
        $this->assertEqualsWithDelta(25.0, (float) $row->transaksi_gagal, 0.01);
        $this->assertEqualsWithDelta(25.0, (float) $row->transaksi_waiting, 0.01);
    }
}
