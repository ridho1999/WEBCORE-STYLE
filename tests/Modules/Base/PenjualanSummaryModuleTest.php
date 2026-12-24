<?php

namespace CoreBank\Master\Tests\Modules\Base;

use CoreBank\Master\Modules\Base\Models\TransferTransaction;
use CoreBank\Master\Modules\Base\PenjualanSummaryModule;
use CoreBank\Master\Tests\TestCase;
use Illuminate\Support\Facades\DB;

class PenjualanSummaryModuleTest extends TestCase
{
    public function test_declares_key_and_no_write_actions(): void
    {
        $module = new PenjualanSummaryModule();

        $this->assertSame('summary_penjualan', $module->key());
        $this->assertSame(
            ['create' => false, 'update' => false, 'delete' => false, 'export' => false, 'import' => false],
            $module->actions(),
        );
    }

    public function test_breaks_down_by_payment_type_and_debit_onus_offus(): void
    {
        DB::table('merchants')->insert([
            'mid' => 'MID-1', 'name' => 'Toko A', 'status' => 'active', 'nmid' => 'NMID-1',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        // Tunai
        TransferTransaction::create(['transaction_id' => 'TT-1', 'mid' => 'MID-1', 'payment_type_id' => 1, 'amount' => 10000, 'transaction_time' => now(), 'transaction_status_id' => 0]);
        // Debit on-us (BIN 606058)
        TransferTransaction::create(['transaction_id' => 'TT-2', 'mid' => 'MID-1', 'payment_type_id' => 2, 'card_no' => '6060581234', 'amount' => 20000, 'transaction_time' => now(), 'transaction_status_id' => 0]);
        // Debit off-us
        TransferTransaction::create(['transaction_id' => 'TT-3', 'mid' => 'MID-1', 'payment_type_id' => 2, 'card_no' => '9999991234', 'amount' => 30000, 'transaction_time' => now(), 'transaction_status_id' => 0]);
        // Kredit
        TransferTransaction::create(['transaction_id' => 'TT-4', 'mid' => 'MID-1', 'payment_type_id' => 3, 'amount' => 40000, 'transaction_time' => now(), 'transaction_status_id' => 0]);
        // QRIS
        TransferTransaction::create(['transaction_id' => 'TT-5', 'mid' => 'MID-1', 'payment_type_id' => 4, 'amount' => 50000, 'transaction_time' => now(), 'transaction_status_id' => 0]);

        $row = (new PenjualanSummaryModule())->baseQuery()->first();

        $this->assertSame('NMID-1', $row->nmid);
        $this->assertSame(1, (int) $row->jml_tunai);
        $this->assertSame(10000.0, (float) $row->nominal_tunai);
        $this->assertSame(1, (int) $row->jml_debit_onus);
        $this->assertSame(20000.0, (float) $row->nominal_debit_onus);
        $this->assertSame(1, (int) $row->jml_debit_offus);
        $this->assertSame(30000.0, (float) $row->nominal_debit_offus);
        $this->assertSame(1, (int) $row->jml_kredit);
        $this->assertSame(1, (int) $row->jml_qris);
        $this->assertSame(5, (int) $row->jml_total);
        $this->assertSame(150000.0, (float) $row->nominal_total);
    }
}
