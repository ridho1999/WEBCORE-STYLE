<?php

namespace CoreBank\Master\Tests\Modules\Base;

use CoreBank\Master\Modules\Base\FeebasedMdrReportModule;
use CoreBank\Master\Modules\Base\Models\ConfigMap;
use CoreBank\Master\Modules\Base\Models\TransferTransaction;
use CoreBank\Master\Tests\TestCase;
use Illuminate\Support\Facades\DB;

class FeebasedMdrReportModuleTest extends TestCase
{
    public function test_declares_key_and_slots(): void
    {
        $module = new FeebasedMdrReportModule();

        $this->assertSame('laporan_feebased_mdr', $module->key());
        $this->assertSame(['header_actions', 'extra_columns', 'extra_filters'], array_keys($module->slots()));
    }

    public function test_declares_no_write_actions_and_no_form_fields(): void
    {
        $module = new FeebasedMdrReportModule();

        $this->assertSame(
            ['create' => false, 'update' => false, 'delete' => false, 'export' => false, 'import' => false],
            $module->actions(),
        );
        $this->assertSame([], $module->formFields());
    }

    public function test_classifies_on_us_off_us_qris_and_credit_with_correct_fees(): void
    {
        ConfigMap::create(['config_map_id' => 'bin_ntt', 'config_map_val' => '456789']);
        ConfigMap::create(['config_map_id' => 'qris_ntt', 'config_map_val' => 'NTT01']);

        DB::table('merchants')->insert([
            'mid' => 'MID-1', 'name' => 'Toko A', 'status' => 'active',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        // On-us: service 800001, kartu berawalan BIN NTT -> fee 0.15%
        TransferTransaction::create([
            'transaction_id' => 'TT-1', 'mid' => 'MID-1', 'tid' => 'TID-1', 'transaction_time' => now(),
            'service_id' => '800001', 'card_no' => '4567891234', 'amount' => 100000, 'transaction_status_id' => 0,
        ]);
        // Off-us: service 800001, kartu BUKAN BIN NTT -> fee 0.45%
        TransferTransaction::create([
            'transaction_id' => 'TT-2', 'mid' => 'MID-1', 'tid' => 'TID-1', 'transaction_time' => now(),
            'service_id' => '800001', 'card_no' => '9999991234', 'amount' => 200000, 'transaction_status_id' => 0,
        ]);
        // Kredit: service 800081 -> fee flat 2%
        TransferTransaction::create([
            'transaction_id' => 'TT-3', 'mid' => 'MID-1', 'tid' => 'TID-1', 'transaction_time' => now(),
            'service_id' => '800081', 'card_no' => '1112223334', 'amount' => 300000, 'transaction_status_id' => 0,
        ]);
        // Transaksi gagal (status != 0) -- tidak boleh ikut terhitung sama sekali.
        TransferTransaction::create([
            'transaction_id' => 'TT-4', 'mid' => 'MID-1', 'tid' => 'TID-1', 'transaction_time' => now(),
            'service_id' => '800001', 'card_no' => '4567891234', 'amount' => 999999, 'transaction_status_id' => 1,
        ]);

        $row = (new FeebasedMdrReportModule())->baseQuery()->first();

        $this->assertSame(1, (int) $row->total_on_us);
        $this->assertSame(100000.0, (float) $row->amount_on_us);
        $this->assertEqualsWithDelta(150.0, (float) $row->fee_on_us, 0.01);

        $this->assertSame(1, (int) $row->total_off_us);
        $this->assertSame(200000.0, (float) $row->amount_off_us);
        $this->assertEqualsWithDelta(900.0, (float) $row->fee_off_us, 0.01);

        $this->assertSame(1, (int) $row->total_credit);
        $this->assertSame(300000.0, (float) $row->amount_credit);
        $this->assertEqualsWithDelta(6000.0, (float) $row->fee_credit, 0.01);
    }
}
