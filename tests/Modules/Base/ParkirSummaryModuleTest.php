<?php

namespace CoreBank\Master\Tests\Modules\Base;

use CoreBank\Master\Modules\Base\ParkirSummaryModule;
use CoreBank\Master\Tests\TestCase;
use Illuminate\Support\Facades\DB;

class ParkirSummaryModuleTest extends TestCase
{
    public function test_declares_key_and_no_write_actions(): void
    {
        $module = new ParkirSummaryModule();

        $this->assertSame('summary_parkir', $module->key());
        $this->assertSame(
            ['create' => false, 'update' => false, 'delete' => false, 'export' => false, 'import' => false],
            $module->actions(),
        );
    }

    public function test_groups_per_terminal_and_computes_success_fail_percentage(): void
    {
        DB::table('merchants')->insert([
            'mid' => 'MID-1', 'name' => 'Toko Parkir A', 'status' => 'active',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        DB::table('park_transaction')->insert([
            ['transaction_id' => 'PARK-1', 'mid' => 'MID-1', 'tid' => 'TID-1', 'amount' => 5000,
                'transaction_time' => now(), 'transaction_status_id' => 0,
                'created_at' => now(), 'updated_at' => now()],
            ['transaction_id' => 'PARK-2', 'mid' => 'MID-1', 'tid' => 'TID-1', 'amount' => 5000,
                'transaction_time' => now(), 'transaction_status_id' => 0,
                'created_at' => now(), 'updated_at' => now()],
            ['transaction_id' => 'PARK-3', 'mid' => 'MID-1', 'tid' => 'TID-1', 'amount' => 5000,
                'transaction_time' => now(), 'transaction_status_id' => 5,
                'created_at' => now(), 'updated_at' => now()],
        ]);

        $row = (new ParkirSummaryModule())->baseQuery()->first();

        $this->assertSame('MID-1', $row->mid);
        $this->assertEqualsWithDelta(66.67, (float) $row->transaksi_berhasil, 0.01);
        $this->assertEqualsWithDelta(33.33, (float) $row->transaksi_gagal, 0.01);
    }
}
