<?php

namespace CoreBank\Master\Tests\Modules\Base;

use CoreBank\Master\Modules\Base\MarketReportModule;
use CoreBank\Master\Modules\Base\Models\BillingDetail;
use CoreBank\Master\Modules\Base\Models\ConfigMap;
use CoreBank\Master\Modules\Base\Models\PasarBilling;
use CoreBank\Master\Modules\Base\Models\PasarTransaction;
use CoreBank\Master\Modules\Base\Models\ReffPaymentType;
use CoreBank\Master\Modules\Base\Models\Toko;
use CoreBank\Master\Tests\TestCase;
use Illuminate\Support\Facades\DB;

class MarketReportModuleTest extends TestCase
{
    public function test_declares_key_and_no_write_actions(): void
    {
        $module = new MarketReportModule();

        $this->assertSame('laporan_market', $module->key());
        $this->assertSame(
            ['create' => false, 'update' => false, 'delete' => false, 'export' => false, 'import' => false],
            $module->actions(),
        );
    }

    public function test_joins_billing_toko_petugas_and_classifies_tipe_bayar(): void
    {
        ConfigMap::create(['config_map_id' => 'bin_kredit_kkpd', 'config_map_val' => '111111']);
        ReffPaymentType::create(['payment_type_id' => 2, 'payment_type_nm' => 'Debit']);

        DB::table('merchants')->insert([
            'mid' => 'MID-1', 'name' => 'Toko A', 'status' => 'active',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('users')->insert([
            'username' => 'petugas1', 'email' => 'p1@example.test', 'full_name' => 'Petugas Satu',
            'password' => 'x', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $toko = Toko::create(['toko_nm' => 'Kios Sayur']);
        $billingDetail = BillingDetail::create(['self_assesment_amount' => 50000, 'self_assesment_cubic_size' => 4]);

        PasarTransaction::create([
            'transaction_id' => 'PASAR-1', 'mid' => 'MID-1', 'tid' => 'TID-1',
            'toko_id' => $toko->id, 'user_uid' => 'petugas1', 'payment_type_id' => 2,
            'card_no' => '6276531234', 'amount' => 10000,
            'transaction_time' => now(), 'transaction_status_id' => 0,
        ]);
        PasarBilling::create([
            'transaction_id' => 'PASAR-1', 'billing_detail_id' => $billingDetail->id,
            'toko_id' => $toko->id, 'create_billing_date' => now(), 'amount' => 10000,
        ]);

        $row = (new MarketReportModule())->baseQuery()->first();

        $this->assertSame('Kios Sayur', $row->toko_nm);
        $this->assertSame('petugas1', $row->username);
        $this->assertSame('Debit', $row->payment_type_nm);
        $this->assertSame('Debit On Us', $row->tipe_bayar);
        $this->assertSame(50000.0, (float) $row->self_assesment_amount);
    }
}
