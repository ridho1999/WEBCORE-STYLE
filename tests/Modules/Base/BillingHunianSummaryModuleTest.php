<?php

namespace CoreBank\Master\Tests\Modules\Base;

use CoreBank\Master\Modules\Base\BillingHunianSummaryModule;
use CoreBank\Master\Tests\TestCase;
use Illuminate\Support\Facades\DB;

class BillingHunianSummaryModuleTest extends TestCase
{
    public function test_declares_key_and_no_write_actions(): void
    {
        $module = new BillingHunianSummaryModule();

        $this->assertSame('summary_billing_hunian', $module->key());
        $this->assertSame(
            ['create' => false, 'update' => false, 'delete' => false, 'export' => false, 'import' => false],
            $module->actions(),
        );
    }

    public function test_excludes_pending_transactions_and_computes_success_fail_percentage(): void
    {
        DB::table('hunian_transaksi')->insert([
            ['transaction_at' => now(), 'branch_code' => '001', 'branch_name' => 'Cabang Satu',
                'merchant_id' => 'M1', 'rusun_name' => 'Rusun M1', 'tid' => 'TID-1',
                'tid_qris' => null, 'terminal_brand' => 'EDC', 'petugas_id' => 1,
                'petugas_name' => 'Nabila', 'status' => 'SUCCESS',
                'created_at' => now(), 'updated_at' => now()],
            ['transaction_at' => now(), 'branch_code' => '001', 'branch_name' => 'Cabang Satu',
                'merchant_id' => 'M1', 'rusun_name' => 'Rusun M1', 'tid' => 'TID-1',
                'tid_qris' => null, 'terminal_brand' => 'EDC', 'petugas_id' => 1,
                'petugas_name' => 'Nabila', 'status' => 'FAILED',
                'created_at' => now(), 'updated_at' => now()],
            ['transaction_at' => now(), 'branch_code' => '001', 'branch_name' => 'Cabang Satu',
                'merchant_id' => 'M1', 'rusun_name' => 'Rusun M1', 'tid' => 'TID-1',
                'tid_qris' => null, 'terminal_brand' => 'EDC', 'petugas_id' => 1,
                'petugas_name' => 'Nabila', 'status' => 'PENDING',
                'created_at' => now(), 'updated_at' => now()],
        ]);

        $row = (new BillingHunianSummaryModule())->baseQuery()->first();

        // PENDING harus dikeluarkan sama sekali dari agregasi (bukan cuma
        // dari pembilang) -- hanya 1 SUCCESS + 1 FAILED, jadi 50/50, bukan
        // 33.33/33.33 andai 3 baris semua ikut dihitung.
        $this->assertEqualsWithDelta(50.0, (float) $row->transaksi_berhasil, 0.01);
        $this->assertEqualsWithDelta(50.0, (float) $row->transaksi_gagal, 0.01);
    }
}
