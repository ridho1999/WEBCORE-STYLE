<?php

namespace CoreBank\Master\Tests\Modules\Base;

use CoreBank\Master\Modules\Base\PumReportModule;
use CoreBank\Master\Tests\TestCase;
use Illuminate\Support\Facades\DB;

class PumReportModuleTest extends TestCase
{
    public function test_declares_key_and_no_write_actions(): void
    {
        $module = new PumReportModule();

        $this->assertSame('laporan_pum', $module->key());
        $this->assertSame(
            ['create' => false, 'update' => false, 'delete' => false, 'export' => false, 'import' => false],
            $module->actions(),
        );
    }

    public function test_only_shows_closed_reward_type_1_rows_and_converts_percentage(): void
    {
        $posRewardId = DB::table('pos_reward')->insertGetId([
            'mid' => 'MID-1', 'date' => '2026-11-01', 'is_closed' => true,
            'reward_type_id' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('pos_reward_detail')->insert([
            'pos_reward_id' => $posRewardId, 'amount' => 1000000, 'amount_accumulation' => 5000000,
            'reward_percentage' => 0.0125, 'reward_amount' => 62500, 'tax_amount' => 12500,
            'nett_reward' => 50000, 'is_parent' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        // Reward type 2 (POSCa) & reward yang belum closed -- keduanya harus
        // tidak muncul di laporan PUM (reward_type_id = 1, is_closed = true).
        $openRewardId = DB::table('pos_reward')->insertGetId([
            'mid' => 'MID-1', 'date' => '2026-11-01', 'is_closed' => false,
            'reward_type_id' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('pos_reward_detail')->insert([
            'pos_reward_id' => $openRewardId, 'amount' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $poscaRewardId = DB::table('pos_reward')->insertGetId([
            'mid' => 'MID-1', 'date' => '2026-11-01', 'is_closed' => true,
            'reward_type_id' => 2, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('pos_reward_detail')->insert([
            'pos_reward_id' => $poscaRewardId, 'amount' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $rows = (new PumReportModule())->baseQuery()->get();

        $this->assertCount(1, $rows);
        $this->assertEqualsWithDelta(1.25, (float) $rows[0]->reward_percentage, 0.0001);
        $this->assertSame(62500.0, (float) $rows[0]->reward_amount);
    }
}
