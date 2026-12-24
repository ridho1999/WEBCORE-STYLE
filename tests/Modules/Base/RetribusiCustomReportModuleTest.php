<?php

namespace CoreBank\Master\Tests\Modules\Base;

use CoreBank\Master\Modules\Base\Models\MerchantGeneralRetribusiType;
use CoreBank\Master\Modules\Base\Models\ReffGeneral;
use CoreBank\Master\Modules\Base\Models\ReffGeneralType;
use CoreBank\Master\Modules\Base\RetribusiCustomReportModule;
use CoreBank\Master\Tests\TestCase;
use Illuminate\Support\Facades\DB;

class RetribusiCustomReportModuleTest extends TestCase
{
    public function test_declares_key_and_no_write_actions(): void
    {
        $module = new RetribusiCustomReportModule();

        $this->assertSame('laporan_retribusi_custom', $module->key());
        $this->assertSame(
            ['create' => false, 'update' => false, 'delete' => false, 'export' => false, 'import' => false],
            $module->actions(),
        );
    }

    public function test_only_includes_common_type_retribusi_and_computes_total_amount(): void
    {
        DB::table('merchants')->insert([
            'mid' => 'MID-1', 'name' => 'Toko Pasar A', 'status' => 'active',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        ReffGeneral::create(['general_id' => 1, 'keterangan' => 'Retribusi Pasar', 'type_retribusi' => 'common']);
        ReffGeneralType::create(['general_type_id' => 1, 'keterangan' => 'Kios']);
        $mtt = MerchantGeneralRetribusiType::create(['general_id' => 1, 'general_type_id' => 1]);

        DB::table('general_retribusi_transaction')->insert([
            'transaction_id' => 'GRT-1', 'mid' => 'MID-1', 'tid' => 'TID-1',
            'transaction_time' => now(), 'transaction_status_id' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('general_retribusi_transaction_detail')->insert([
            'transaction_id' => 'GRT-1', 'merchant_general_retribusi_type_id' => $mtt->id,
            'qty' => 3, 'harga' => 5000,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        // Retribusi hewan (noncommon) -- harus tidak muncul di laporan ini.
        ReffGeneral::create(['general_id' => 2, 'keterangan' => 'Retribusi Hewan', 'type_retribusi' => 'noncommon']);
        $mttHewan = MerchantGeneralRetribusiType::create(['general_id' => 2, 'general_type_id' => 1]);
        DB::table('general_retribusi_transaction')->insert([
            'transaction_id' => 'GRT-2', 'mid' => 'MID-1', 'tid' => 'TID-1',
            'transaction_time' => now(), 'transaction_status_id' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('general_retribusi_transaction_detail')->insert([
            'transaction_id' => 'GRT-2', 'merchant_general_retribusi_type_id' => $mttHewan->id,
            'qty' => 1, 'harga' => 1000,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $rows = (new RetribusiCustomReportModule())->baseQuery()->get();

        $this->assertCount(1, $rows);
        $this->assertSame('Retribusi Pasar', $rows->first()->kategori);
        $this->assertSame('Kios', $rows->first()->jenis);
        $this->assertSame(15000.0, (float) $rows->first()->total_amount);
    }
}
