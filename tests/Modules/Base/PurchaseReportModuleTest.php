<?php

namespace CoreBank\Master\Tests\Modules\Base;

use CoreBank\Master\Modules\Base\Models\ConfigMap;
use CoreBank\Master\Modules\Base\Models\PurchaseTransaction;
use CoreBank\Master\Modules\Base\PurchaseReportModule;
use CoreBank\Master\Tests\TestCase;
use Illuminate\Support\Facades\DB;

class PurchaseReportModuleTest extends TestCase
{
    public function test_declares_key_and_no_write_actions(): void
    {
        $module = new PurchaseReportModule();

        $this->assertSame('laporan_purchase', $module->key());
        $this->assertSame(
            ['create' => false, 'update' => false, 'delete' => false, 'export' => false, 'import' => false],
            $module->actions(),
        );
    }

    public function test_classifies_tipe_bayar_by_card_bin(): void
    {
        ConfigMap::create(['config_map_id' => 'bin_kredit_kkpd', 'config_map_val' => '111111']);

        DB::table('merchants')->insert([
            'mid' => 'MID-1', 'name' => 'Toko A', 'status' => 'active',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        PurchaseTransaction::create([
            'transaction_id' => 'PT-1', 'mid' => 'MID-1', 'card_no' => '6276531234',
            'amount' => 10000, 'transaction_time' => now(), 'transaction_status_id' => 0,
        ]);
        PurchaseTransaction::create([
            'transaction_id' => 'PT-2', 'mid' => 'MID-1', 'card_no' => '9999991234',
            'amount' => 20000, 'transaction_time' => now(), 'transaction_status_id' => 0,
        ]);
        PurchaseTransaction::create([
            'transaction_id' => 'PT-3', 'mid' => 'MID-1', 'card_no' => '1111111234',
            'amount' => 30000, 'transaction_time' => now(), 'transaction_status_id' => 0,
        ]);

        $rows = (new PurchaseReportModule())->baseQuery()->orderBy('id')->get();

        $this->assertSame('Transaksi On Us', $rows[0]->tipe_bayar);
        $this->assertSame('Transaksi Off Us', $rows[1]->tipe_bayar);
        $this->assertSame('Transaksi Kredit Bank Daerah', $rows[2]->tipe_bayar);
    }

    public function test_row_carries_real_primary_key_as_id(): void
    {
        $pt = PurchaseTransaction::create([
            'transaction_id' => 'PT-1', 'amount' => 1, 'transaction_time' => now(), 'transaction_status_id' => 0,
        ]);

        $row = (new PurchaseReportModule())->baseQuery()->first();

        $this->assertSame($pt->id, $row->id);
    }
}
