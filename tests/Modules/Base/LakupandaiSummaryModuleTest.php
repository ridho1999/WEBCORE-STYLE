<?php

namespace CoreBank\Master\Tests\Modules\Base;

use CoreBank\Master\Modules\Base\LakupandaiSummaryModule;
use CoreBank\Master\Modules\Base\Models\ConfigMap;
use CoreBank\Master\Modules\Base\Models\DeviceBrand;
use CoreBank\Master\Modules\Base\Models\Transaction;
use CoreBank\Master\Tests\TestCase;
use Illuminate\Support\Facades\DB;

class LakupandaiSummaryModuleTest extends TestCase
{
    public function test_declares_key_columns_and_slots(): void
    {
        $module = new LakupandaiSummaryModule();

        $this->assertSame('summary_lakupandai', $module->key());
        $this->assertSame(['header_actions', 'extra_columns', 'extra_filters'], array_keys($module->slots()));
        $this->assertContains('nominal_total', array_column($module->columns(), 'key'));
    }

    public function test_declares_no_write_actions_and_no_form_fields(): void
    {
        $module = new LakupandaiSummaryModule();

        $this->assertSame(
            ['create' => false, 'update' => false, 'delete' => false, 'export' => false, 'import' => false],
            $module->actions(),
        );
        $this->assertSame([], $module->formFields());
    }

    public function test_aggregates_only_whitelisted_lakupandai_services(): void
    {
        $mobileBrand = DeviceBrand::create(['name' => 'Mobile Brand']);
        ConfigMap::create(['config_map_id' => 'id_brand_mobile', 'config_map_val' => (string) $mobileBrand->id]);

        DB::table('merchants')->insert([
            'mid' => 'MID-1', 'name' => 'Toko A', 'status' => 'active', 'cabang_id' => null,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('devices')->insert([
            'serial_number' => 'SN-1', 'imei' => 'IMEI-1', 'device_brand_id' => $mobileBrand->id,
            'tid_qris' => 'QRIS-1', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $deviceId = DB::table('devices')->where('serial_number', 'SN-1')->value('id');

        // Service whitelisted (600006) — ikut terhitung.
        Transaction::create([
            'transaction_id' => 'TRX-1', 'mid' => 'MID-1', 'tid' => 'TID-1', 'device_id' => $deviceId,
            'service_id' => '600006', 'transaction_time' => now(), 'transaction_status_id' => 0, 'amount' => 10000,
        ]);
        // Service TIDAK whitelisted — tidak boleh ikut terhitung.
        Transaction::create([
            'transaction_id' => 'TRX-2', 'mid' => 'MID-1', 'tid' => 'TID-1', 'device_id' => $deviceId,
            'service_id' => '999999', 'transaction_time' => now(), 'transaction_status_id' => 0, 'amount' => 99999,
        ]);

        $row = (new LakupandaiSummaryModule())->baseQuery()->first();

        $this->assertNotNull($row);
        $this->assertSame(1, (int) $row->jml_total);
        $this->assertSame(10000.0, (float) $row->nominal_total);
        $this->assertSame('Mobile', $row->name_brand);
        $this->assertSame('QRIS-1', $row->tid_qris);
    }
}
