<?php

namespace CoreBank\Master\Tests\Modules\Base;

use CoreBank\Master\Modules\Base\BillingSampahReportModule;
use CoreBank\Master\Modules\Base\Models\BillingDetail;
use CoreBank\Master\Modules\Base\Models\ReffBillingStatus;
use CoreBank\Master\Modules\Base\Models\WasteMember;
use CoreBank\Master\Tests\TestCase;
use Illuminate\Support\Facades\DB;

class BillingSampahReportModuleTest extends TestCase
{
    public function test_declares_key_and_no_write_actions(): void
    {
        $module = new BillingSampahReportModule();

        $this->assertSame('laporan_billing_sampah', $module->key());
        $this->assertSame(
            ['create' => false, 'update' => false, 'delete' => false, 'export' => false, 'import' => false],
            $module->actions(),
        );
    }

    public function test_exposes_raw_amounts_and_billing_status_instead_of_diputihkan_text(): void
    {
        DB::table('merchants')->insert([
            'mid' => 'MID-1', 'name' => 'Toko Sampah A', 'status' => 'active',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $member = WasteMember::create(['member_nm' => 'Budi Anggota', 'member_kd' => 'WM-001', 'mid' => 'MID-1']);
        $billingDetail = BillingDetail::create([
            'self_assesment_amount' => 30000, 'self_assesment_cubic_size' => 2,
            'total_amount' => 60000, 'total_billing_penalty' => 5000,
        ]);
        ReffBillingStatus::create(['billing_status_id' => 4, 'billing_status_translate' => 'Diputihkan']);

        DB::table('waste_billing')->insert([
            'transaction_id' => 'WT-1', 'billing_detail_id' => $billingDetail->id,
            'waste_member_id' => $member->id, 'create_billing_date' => now(),
            'billing_status_id' => 4,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $row = (new BillingSampahReportModule())->baseQuery()->first();

        $this->assertSame('Budi Anggota', $row->member_nm);
        $this->assertSame(4, (int) $row->billing_status_id);
        $this->assertSame('Diputihkan', $row->billing_status_name);
        // Nilai numerik asli tetap ada apa adanya, bukan diganti teks
        // "Diputihkan" seperti di formatRow() project lama.
        $this->assertSame(60000.0, (float) $row->total_amount);
        $this->assertSame(5000.0, (float) $row->total_billing_penalty);
    }
}
