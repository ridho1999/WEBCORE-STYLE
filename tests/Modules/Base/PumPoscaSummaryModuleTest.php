<?php

namespace CoreBank\Master\Tests\Modules\Base;

use CoreBank\Master\Modules\Base\PumPoscaSummaryModule;
use CoreBank\Master\Tests\TestCase;
use Illuminate\Support\Facades\DB;

class PumPoscaSummaryModuleTest extends TestCase
{
    public function test_declares_key_and_no_write_actions(): void
    {
        $module = new PumPoscaSummaryModule();

        $this->assertSame('summary_pum_posca', $module->key());
        $this->assertSame(
            ['create' => false, 'update' => false, 'delete' => false, 'export' => false, 'import' => false],
            $module->actions(),
        );
    }

    public function test_splits_reward_amount_into_pum_and_posca_columns_by_reward_type(): void
    {
        $pumRewardId = DB::table('pos_reward')->insertGetId([
            'mid' => 'MID-1', 'date' => '2026-11-01', 'is_closed' => true, 'is_paid' => true,
            'reward_type_id' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('pos_reward_detail')->insert([
            'pos_reward_id' => $pumRewardId, 'name' => 'Toko Maju', 'amount_accumulation' => 5000000,
            'reward_amount' => 62500, 'is_parent' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $poscaRewardId = DB::table('pos_reward')->insertGetId([
            'mid' => 'MID-1', 'date' => '2026-11-01', 'is_closed' => true, 'is_paid' => true,
            'reward_type_id' => 2, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('pos_reward_detail')->insert([
            'pos_reward_id' => $poscaRewardId, 'name' => 'Toko Maju', 'amount_accumulation' => 2000000,
            'reward_amount' => 40000, 'is_parent' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        // Belum dibayar (is_paid=false) -- harus tidak muncul sama sekali.
        $unpaidRewardId = DB::table('pos_reward')->insertGetId([
            'mid' => 'MID-1', 'date' => '2026-11-01', 'is_closed' => true, 'is_paid' => false,
            'reward_type_id' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('pos_reward_detail')->insert([
            'pos_reward_id' => $unpaidRewardId, 'name' => 'Toko Maju', 'is_parent' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $rows = (new PumPoscaSummaryModule())->baseQuery()->orderBy('prd.id')->get();

        $this->assertCount(2, $rows);
        $this->assertSame(62500.0, (float) $rows[0]->reward_amount_pum);
        $this->assertSame(0.0, (float) $rows[0]->reward_amount_posca);
        $this->assertSame(0.0, (float) $rows[1]->reward_amount_pum);
        $this->assertSame(40000.0, (float) $rows[1]->reward_amount_posca);
    }
}
