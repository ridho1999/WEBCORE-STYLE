<?php

namespace CoreBank\Master\Tests\Modules\Base;

use CoreBank\Master\Modules\Base\FeeBasedMdrSummaryModule;
use CoreBank\Master\Modules\Base\Models\ConfigMap;
use CoreBank\Master\Modules\Base\Models\TransferTransaction;
use CoreBank\Master\Tests\TestCase;
use Illuminate\Support\Facades\DB;

class FeeBasedMdrSummaryModuleTest extends TestCase
{
    public function test_declares_key_and_no_write_actions(): void
    {
        $module = new FeeBasedMdrSummaryModule();

        $this->assertSame('summary_feebased_mdr', $module->key());
        $this->assertSame(
            ['create' => false, 'update' => false, 'delete' => false, 'export' => false, 'import' => false],
            $module->actions(),
        );
    }

    public function test_counts_distinct_merchants_per_branch(): void
    {
        ConfigMap::create(['config_map_id' => 'bin_ntt', 'config_map_val' => '456789']);
        ConfigMap::create(['config_map_id' => 'qris_ntt', 'config_map_val' => 'NTT01']);

        $cabangId = DB::table('reff_cabang')->insertGetId([
            'name_cabang' => 'Cabang A', 'kode_cabang' => 'CAB-A', 'jenis_cabang' => 'utama',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('merchants')->insert([
            ['mid' => 'MID-1', 'name' => 'Toko A', 'status' => 'active', 'cabang_id' => $cabangId, 'created_at' => now(), 'updated_at' => now()],
            ['mid' => 'MID-2', 'name' => 'Toko B', 'status' => 'active', 'cabang_id' => $cabangId, 'created_at' => now(), 'updated_at' => now()],
        ]);

        TransferTransaction::create(['transaction_id' => 'TT-1', 'mid' => 'MID-1', 'service_id' => '800001', 'card_no' => '456789123', 'amount' => 10000, 'transaction_time' => now(), 'transaction_status_id' => 0]);
        TransferTransaction::create(['transaction_id' => 'TT-2', 'mid' => 'MID-2', 'service_id' => '800001', 'card_no' => '456789456', 'amount' => 20000, 'transaction_time' => now(), 'transaction_status_id' => 0]);

        $row = (new FeeBasedMdrSummaryModule())->baseQuery()->first();

        $this->assertSame('CAB-A', $row->kode_cabang);
        $this->assertSame(2, (int) $row->total_merchant);
        $this->assertSame(2, (int) $row->total_on_us);
        $this->assertSame(30000.0, (float) $row->amount_on_us);
    }
}
