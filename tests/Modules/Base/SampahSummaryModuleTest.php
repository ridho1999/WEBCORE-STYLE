<?php

namespace CoreBank\Master\Tests\Modules\Base;

use CoreBank\Master\Modules\Base\SampahSummaryModule;
use CoreBank\Master\Tests\TestCase;
use Illuminate\Support\Facades\DB;

class SampahSummaryModuleTest extends TestCase
{
    public function test_declares_key_and_no_write_actions(): void
    {
        $module = new SampahSummaryModule();

        $this->assertSame('summary_sampah', $module->key());
        $this->assertSame(
            ['create' => false, 'update' => false, 'delete' => false, 'export' => false, 'import' => false],
            $module->actions(),
        );
    }

    public function test_groups_per_terminal_and_computes_success_fail_percentage(): void
    {
        DB::table('merchants')->insert([
            'mid' => 'MID-1', 'name' => 'Toko Sampah A', 'status' => 'active',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('users')->insert([
            'username' => 'petugas1', 'email' => 'p1@example.test', 'full_name' => 'Petugas Satu',
            'password' => 'x', 'created_at' => now(), 'updated_at' => now(),
        ]);

        DB::table('waste_transaction')->insert([
            ['transaction_id' => 'WT-1', 'mid' => 'MID-1', 'tid' => 'TID-1', 'user_uid' => 'petugas1',
                'transaction_time' => now(), 'transaction_status_id' => 0,
                'created_at' => now(), 'updated_at' => now()],
            ['transaction_id' => 'WT-2', 'mid' => 'MID-1', 'tid' => 'TID-1', 'user_uid' => 'petugas1',
                'transaction_time' => now(), 'transaction_status_id' => 0,
                'created_at' => now(), 'updated_at' => now()],
            ['transaction_id' => 'WT-3', 'mid' => 'MID-1', 'tid' => 'TID-1', 'user_uid' => 'petugas1',
                'transaction_time' => now(), 'transaction_status_id' => 7,
                'created_at' => now(), 'updated_at' => now()],
        ]);

        $row = (new SampahSummaryModule())->baseQuery()->first();

        $this->assertSame('petugas1', $row->username);
        $this->assertEqualsWithDelta(66.67, (float) $row->transaksi_berhasil, 0.01);
        $this->assertEqualsWithDelta(33.33, (float) $row->transaksi_gagal, 0.01);
    }
}
