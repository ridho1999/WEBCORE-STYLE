<?php

namespace CoreBank\Master\Tests\Modules\Base;

use CoreBank\Master\Modules\Base\BillingMarketReportModule;
use CoreBank\Master\Modules\Base\Models\BillingDetail;
use CoreBank\Master\Modules\Base\Models\PasarBilling;
use CoreBank\Master\Modules\Base\Models\ReffBillingStatus;
use CoreBank\Master\Modules\Base\Models\Toko;
use CoreBank\Master\Tests\TestCase;
use Illuminate\Support\Facades\DB;

class BillingMarketReportModuleTest extends TestCase
{
    public function test_declares_key_and_no_write_actions(): void
    {
        $module = new BillingMarketReportModule();

        $this->assertSame('laporan_billing_market', $module->key());
        $this->assertSame(
            ['create' => false, 'update' => false, 'delete' => false, 'export' => false, 'import' => false],
            $module->actions(),
        );
        $this->assertSame([], $module->formFields());
    }

    public function test_joins_toko_merchant_and_billing_status(): void
    {
        ReffBillingStatus::create(['billing_status_id' => 1, 'billing_status_translate' => 'Belum Dibayar']);

        DB::table('merchants')->insert([
            'mid' => 'MID-1', 'name' => 'Toko A', 'status' => 'active',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $toko = Toko::create(['toko_nm' => 'Kios Sayur', 'mid' => 'MID-1']);
        $billingDetail = BillingDetail::create([
            'self_assesment_amount' => 50000, 'total_amount' => 75000, 'total_billing_penalty' => 5000,
        ]);

        PasarBilling::create([
            'transaction_id' => 'PASAR-1', 'billing_detail_id' => $billingDetail->id,
            'toko_id' => $toko->id, 'create_billing_date' => now(), 'billing_status_id' => 1,
        ]);

        $row = (new BillingMarketReportModule())->baseQuery()->first();

        $this->assertSame('Kios Sayur', $row->toko_nm);
        $this->assertSame('Belum Dibayar', $row->billing_status_translate);
        $this->assertSame(75000.0, (float) $row->total_amount);
        $this->assertSame(5000.0, (float) $row->total_billing_penalty);
    }
}
