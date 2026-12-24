<?php

namespace CoreBank\Master\Tests\Modules\Base;

use CoreBank\Master\Modules\Base\Models\MerchantGeneralRetribusiType;
use CoreBank\Master\Modules\Base\Models\ReffGeneral;
use CoreBank\Master\Modules\Base\Models\ReffGeneralType;
use CoreBank\Master\Modules\Base\RetribusiHewanReportModule;
use CoreBank\Master\Tests\TestCase;
use Illuminate\Support\Facades\DB;

class RetribusiHewanReportModuleTest extends TestCase
{
    public function test_declares_key_and_no_write_actions(): void
    {
        $module = new RetribusiHewanReportModule();

        $this->assertSame('laporan_retribusi_hewan', $module->key());
        $this->assertSame(
            ['create' => false, 'update' => false, 'delete' => false, 'export' => false, 'import' => false],
            $module->actions(),
        );
    }

    public function test_computes_sale_count_and_joins_checkout_batch_resi(): void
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
            'nomor' => 'REF-001', 'nama' => 'Pak Juragan',
            'transaction_time' => now(), 'transaction_status_id' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('general_retribusi_transaction_detail')->insert([
            'transaction_id' => 'GRT-H-1', 'merchant_general_retribusi_type_id' => $mtt->id,
            'qty' => 2, 'harga' => 10000,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('general_retribusi_transaction_checkout')->insert([
            'transaction_id' => 'GRT-H-1', 'merchant_general_retribusi_type_id' => $mtt->id,
            'original_qty' => 10, 'remaining_qty' => 3, 'harga' => 12000,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('general_retribusi_checkout_batch')->insert([
            ['transaction_id' => 'GRT-H-1', 'no_resi_checkout' => 'CO-1', 'created_at' => now(), 'updated_at' => now()],
            ['transaction_id' => 'GRT-H-1', 'no_resi_checkout' => 'CO-2', 'created_at' => now(), 'updated_at' => now()],
        ]);

        $row = (new RetribusiHewanReportModule())->baseQuery()->first();

        $this->assertSame('Pak Juragan', $row->nama);
        $this->assertSame('REF-001', $row->nomor);
        $this->assertEqualsWithDelta(7.0, (float) $row->sale_count, 0.001);
        $this->assertStringContainsString('CO-1', $row->resi_checkout);
        $this->assertStringContainsString('CO-2', $row->resi_checkout);
    }
}
