<?php

namespace CoreBank\Master\Tests\Modules\Base;

use CoreBank\Master\Modules\Base\HewanSummaryModule;
use CoreBank\Master\Modules\Base\Models\MerchantGeneralRetribusiType;
use CoreBank\Master\Modules\Base\Models\ReffGeneral;
use CoreBank\Master\Modules\Base\Models\ReffGeneralType;
use CoreBank\Master\Tests\TestCase;
use Illuminate\Support\Facades\DB;

class HewanSummaryModuleTest extends TestCase
{
    public function test_declares_key_and_no_write_actions(): void
    {
        $module = new HewanSummaryModule();

        $this->assertSame('summary_hewan', $module->key());
        $this->assertSame(
            ['create' => false, 'update' => false, 'delete' => false, 'export' => false, 'import' => false],
            $module->actions(),
        );
    }

    public function test_only_includes_noncommon_type_retribusi(): void
    {
        DB::table('merchants')->insert([
            'mid' => 'MID-1', 'name' => 'Pasar Hewan A', 'status' => 'active',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        ReffGeneral::create(['general_id' => 1, 'keterangan' => 'Retribusi Sapi', 'type_retribusi' => 'noncommon']);
        ReffGeneralType::create(['general_type_id' => 1, 'keterangan' => 'Jual Beli']);
        $mtt = MerchantGeneralRetribusiType::create(['general_id' => 1, 'general_type_id' => 1]);

        DB::table('general_retribusi_transaction')->insert([
            'transaction_id' => 'GRT-H-1', 'mid' => 'MID-1', 'tid' => 'TID-1',
            'transaction_time' => now(), 'transaction_status_id' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('general_retribusi_transaction_detail')->insert([
            'transaction_id' => 'GRT-H-1', 'merchant_general_retribusi_type_id' => $mtt->id,
            'qty' => 2, 'harga' => 10000,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        // Retribusi umum (common) -- harus tidak muncul di summary ini.
        ReffGeneral::create(['general_id' => 2, 'keterangan' => 'Retribusi Pasar', 'type_retribusi' => 'common']);
        $mttCommon = MerchantGeneralRetribusiType::create(['general_id' => 2, 'general_type_id' => 1]);
        DB::table('general_retribusi_transaction')->insert([
            'transaction_id' => 'GRT-C-1', 'mid' => 'MID-1', 'tid' => 'TID-1',
            'transaction_time' => now(), 'transaction_status_id' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('general_retribusi_transaction_detail')->insert([
            'transaction_id' => 'GRT-C-1', 'merchant_general_retribusi_type_id' => $mttCommon->id,
            'qty' => 1, 'harga' => 1000,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $rows = (new HewanSummaryModule())->baseQuery()->get();

        $this->assertCount(1, $rows);
        $this->assertSame('Retribusi Sapi', $rows->first()->keterangan_general);
        $this->assertSame(20000.0, (float) $rows->first()->nominal_berhasil);
    }
}
