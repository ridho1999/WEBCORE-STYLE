<?php

namespace CoreBank\Master\Tests\Modules\Base;

use CoreBank\Master\Modules\Base\PumPosCaReportModule;
use CoreBank\Master\Tests\TestCase;
use Illuminate\Support\Facades\DB;

class PumPosCaReportModuleTest extends TestCase
{
    public function test_declares_key_and_no_write_actions(): void
    {
        $module = new PumPosCaReportModule();

        $this->assertSame('laporan_pum_posca', $module->key());
        $this->assertSame(
            ['create' => false, 'update' => false, 'delete' => false, 'export' => false, 'import' => false],
            $module->actions(),
        );
    }

    public function test_counts_cashiers_under_parent_row_only(): void
    {
        $posRewardId = DB::table('pos_reward')->insertGetId([
            'mid' => 'MID-1', 'date' => '2026-11-01', 'note' => 'Reward Nov 2026',
            'is_closed' => true, 'reward_type_id' => 2,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        // Satu baris parent (cashier_id null, name terisi) + dua baris kasir
        // (cashier_id terisi) di bawah pos_reward yang sama.
        DB::table('pos_reward_detail')->insert([
            ['pos_reward_id' => $posRewardId, 'cashier_id' => null, 'name' => 'Toko Maju',
                'amount' => 0, 'amount_accumulation' => 0, 'reward_percentage' => 0.01,
                'reward_amount' => 0, 'tax_amount' => 0, 'nett_reward' => 0, 'is_parent' => true,
                'created_at' => now(), 'updated_at' => now()],
            ['pos_reward_id' => $posRewardId, 'cashier_id' => 1, 'name' => 'Kasir A',
                'amount' => 0, 'amount_accumulation' => 0, 'reward_percentage' => 0,
                'reward_amount' => 0, 'tax_amount' => 0, 'nett_reward' => 0, 'is_parent' => false,
                'created_at' => now(), 'updated_at' => now()],
            ['pos_reward_id' => $posRewardId, 'cashier_id' => 2, 'name' => 'Kasir B',
                'amount' => 0, 'amount_accumulation' => 0, 'reward_percentage' => 0,
                'reward_amount' => 0, 'tax_amount' => 0, 'nett_reward' => 0, 'is_parent' => false,
                'created_at' => now(), 'updated_at' => now()],
        ]);

        $rows = (new PumPosCaReportModule())->baseQuery()->orderBy('prd.id')->get();

        $this->assertSame('Toko Maju', $rows[0]->name);
        $this->assertSame(2, (int) $rows[0]->total_cashier);
        $this->assertNull($rows[1]->total_cashier);
        $this->assertNull($rows[2]->total_cashier);
    }
}
