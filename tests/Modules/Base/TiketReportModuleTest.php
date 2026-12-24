<?php

namespace CoreBank\Master\Tests\Modules\Base;

use CoreBank\Master\Modules\Base\TiketReportModule;
use CoreBank\Master\Tests\TestCase;
use Illuminate\Support\Facades\DB;

class TiketReportModuleTest extends TestCase
{
    public function test_declares_key_and_no_write_actions(): void
    {
        $module = new TiketReportModule();

        $this->assertSame('laporan_tiket', $module->key());
        $this->assertSame(
            ['create' => false, 'update' => false, 'delete' => false, 'export' => false, 'import' => false],
            $module->actions(),
        );
    }

    public function test_resolves_ticket_category_and_type_as_distinct_keys_and_computes_total(): void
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
            'transaction_id' => 'TT-1', 'mid' => 'MID-1', 'tid' => 'TID-1',
            'payment_type_id' => 1, 'transaction_status_id' => 0,
            'transaction_time' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('ticket_transaction_detail')->insert([
            'transaction_id' => 'TT-1', 'mttid' => $mttid, 'qty' => 3, 'harga' => 15000,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $row = (new TiketReportModule())->baseQuery()->first();

        $this->assertSame('Dewasa', $row->ticket_cat);
        $this->assertSame('Reguler', $row->ticket_type);
        $this->assertSame(45000.0, (float) $row->total_amount);
        $this->assertSame('Tunai', $row->tipe_bayar);
    }
}
