<?php

namespace CoreBank\Master\Tests\Modules\Base;

use CoreBank\Master\Modules\Base\Models\PasarTransaction;
use CoreBank\Master\Modules\Base\Models\Toko;
use CoreBank\Master\Modules\Base\PasarSummaryModule;
use CoreBank\Master\Tests\TestCase;
use Illuminate\Support\Facades\DB;

class PasarSummaryModuleTest extends TestCase
{
    public function test_declares_key_and_no_write_actions(): void
    {
        $module = new PasarSummaryModule();

        $this->assertSame('summary_pasar', $module->key());
        $this->assertSame(
            ['create' => false, 'update' => false, 'delete' => false, 'export' => false, 'import' => false],
            $module->actions(),
        );
    }

    public function test_aggregates_success_and_failure_counts_per_toko(): void
    {
        DB::table('merchants')->insert([
            'mid' => 'MID-1', 'name' => 'Toko A', 'status' => 'active',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $toko = Toko::create(['toko_nm' => 'Kios Sayur', 'mid' => 'MID-1']);

        PasarTransaction::create(['transaction_id' => 'PASAR-1', 'mid' => 'MID-1', 'toko_id' => $toko->id, 'amount' => 10000, 'transaction_time' => now(), 'transaction_status_id' => 0]);
        PasarTransaction::create(['transaction_id' => 'PASAR-2', 'mid' => 'MID-1', 'toko_id' => $toko->id, 'amount' => 20000, 'transaction_time' => now(), 'transaction_status_id' => 0]);
        PasarTransaction::create(['transaction_id' => 'PASAR-3', 'mid' => 'MID-1', 'toko_id' => $toko->id, 'amount' => 30000, 'transaction_time' => now(), 'transaction_status_id' => 1]);

        $row = (new PasarSummaryModule())->baseQuery()->first();

        $this->assertSame('Kios Sayur', $row->toko_nm);
        $this->assertSame(2, (int) $row->qty_berhasil);
        $this->assertSame(30000.0, (float) $row->jumlah_berhasil);
        $this->assertSame(1, (int) $row->qty_gagal);
        $this->assertSame(30000.0, (float) $row->jumlah_gagal);
        $this->assertEqualsWithDelta(66.67, (float) $row->transaksi_berhasil, 0.01);
    }
}
