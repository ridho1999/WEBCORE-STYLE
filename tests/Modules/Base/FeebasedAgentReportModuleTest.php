<?php

namespace CoreBank\Master\Tests\Modules\Base;

use CoreBank\Master\Modules\Base\FeebasedAgentReportModule;
use CoreBank\Master\Modules\Base\Models\PurchaseTransaction;
use CoreBank\Master\Tests\TestCase;
use Illuminate\Support\Facades\DB;

class FeebasedAgentReportModuleTest extends TestCase
{
    public function test_declares_key_and_no_write_actions(): void
    {
        $module = new FeebasedAgentReportModule();

        $this->assertSame('laporan_feebased_agent', $module->key());
        $this->assertSame(
            ['create' => false, 'update' => false, 'delete' => false, 'export' => false, 'import' => false],
            $module->actions(),
        );
    }

    public function test_only_includes_whitelisted_product_groups_and_successful_transactions(): void
    {
        DB::table('merchants')->insert([
            'mid' => 'MID-1', 'name' => 'Toko A', 'status' => 'active',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        // Whitelisted (TSELPRE), sukses -- ikut.
        PurchaseTransaction::create([
            'transaction_id' => 'PT-1', 'mid' => 'MID-1', 'tid' => 'TID-1', 'product_group_id' => 'TSELPRE',
            'amount' => 10000, 'fee' => 1000, 'nett_mdr' => 600, 'fee_agent' => 400,
            'transaction_time' => now(), 'transaction_status_id' => 0,
        ]);
        // Whitelisted tapi gagal -- tidak ikut.
        PurchaseTransaction::create([
            'transaction_id' => 'PT-2', 'mid' => 'MID-1', 'tid' => 'TID-1', 'product_group_id' => 'TSELPRE',
            'amount' => 99999, 'fee' => 9999, 'transaction_time' => now(), 'transaction_status_id' => 1,
        ]);
        // Bukan whitelist -- tidak ikut.
        PurchaseTransaction::create([
            'transaction_id' => 'PT-3', 'mid' => 'MID-1', 'tid' => 'TID-1', 'product_group_id' => 'OTHERPROD',
            'amount' => 99999, 'fee' => 9999, 'transaction_time' => now(), 'transaction_status_id' => 0,
        ]);

        $row = (new FeebasedAgentReportModule())->baseQuery()->first();

        $this->assertSame(1, (int) $row->total);
        $this->assertSame(10000.0, (float) $row->amount);
        $this->assertSame(1000.0, (float) $row->fee);
        $this->assertSame(600.0, (float) $row->nett_mdr);
        $this->assertSame(400.0, (float) $row->fee_agent);
    }
}
