<?php

namespace CoreBank\Master\Tests\Modules\Base;

use CoreBank\Master\Modules\Base\TiketSummaryModule;
use CoreBank\Master\Tests\TestCase;
use Illuminate\Support\Facades\DB;

class TiketSummaryModuleTest extends TestCase
{
    public function test_declares_key_and_no_write_actions(): void
    {
        $module = new TiketSummaryModule();

        $this->assertSame('summary_tiket', $module->key());
        $this->assertSame(
            ['create' => false, 'update' => false, 'delete' => false, 'export' => false, 'import' => false],
            $module->actions(),
        );
    }

    public function test_sums_nominal_and_computes_success_fail_percentage_per_terminal(): void
    {
        DB::table('merchants')->insert([
            'mid' => 'MID-1', 'name' => 'Loket Wisata A', 'status' => 'active',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('reff_ticket')->insert(['ticket_id' => 1, 'keterangan' => 'Dewasa', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('reff_ticket_type')->insert(['ticket_type_id' => 1, 'keterangan' => 'Reguler', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('merchant_ticket_type')->insert(['ticket_id' => 1, 'ticket_type_id' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $mttid = DB::table('merchant_ticket_type')->value('mttid');

        DB::table('ticket_transaction')->insert([
            ['transaction_id' => 'TT-1', 'mid' => 'MID-1', 'tid' => 'TID-1',
                'payment_type_id' => 1, 'transaction_status_id' => 0,
                'transaction_time' => now(), 'created_at' => now(), 'updated_at' => now()],
            ['transaction_id' => 'TT-2', 'mid' => 'MID-1', 'tid' => 'TID-1',
                'payment_type_id' => 1, 'transaction_status_id' => 0,
                'transaction_time' => now(), 'created_at' => now(), 'updated_at' => now()],
            ['transaction_id' => 'TT-3', 'mid' => 'MID-1', 'tid' => 'TID-1',
                'payment_type_id' => 1, 'transaction_status_id' => 7,
                'transaction_time' => now(), 'created_at' => now(), 'updated_at' => now()],
        ]);
        DB::table('ticket_transaction_detail')->insert([
            ['transaction_id' => 'TT-1', 'mttid' => $mttid, 'qty' => 2, 'harga' => 10000, 'created_at' => now(), 'updated_at' => now()],
            ['transaction_id' => 'TT-2', 'mttid' => $mttid, 'qty' => 1, 'harga' => 10000, 'created_at' => now(), 'updated_at' => now()],
            ['transaction_id' => 'TT-3', 'mttid' => $mttid, 'qty' => 5, 'harga' => 10000, 'created_at' => now(), 'updated_at' => now()],
        ]);

        $row = (new TiketSummaryModule())->baseQuery()->first();

        $this->assertSame(2, (int) $row->qty_berhasil);
        $this->assertSame(30000.0, (float) $row->nominal_berhasil);
        $this->assertSame(1, (int) $row->qty_gagal);
        $this->assertSame(50000.0, (float) $row->nominal_gagal);
        $this->assertEqualsWithDelta(66.67, (float) $row->transaksi_berhasil, 0.01);
        $this->assertEqualsWithDelta(33.33, (float) $row->transaksi_gagal, 0.01);
    }
}
