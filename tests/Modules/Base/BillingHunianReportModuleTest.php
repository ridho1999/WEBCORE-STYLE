<?php

namespace CoreBank\Master\Tests\Modules\Base;

use CoreBank\Master\Modules\Base\BillingHunianReportModule;
use CoreBank\Master\Tests\TestCase;
use Illuminate\Support\Facades\DB;

class BillingHunianReportModuleTest extends TestCase
{
    public function test_declares_key_and_no_write_actions(): void
    {
        $module = new BillingHunianReportModule();

        $this->assertSame('laporan_billing_hunian', $module->key());
        $this->assertSame(
            ['create' => false, 'update' => false, 'delete' => false, 'export' => false, 'import' => false],
            $module->actions(),
        );
    }

    public function test_translates_payment_method_category_and_status_labels(): void
    {
        DB::table('hunian_transaksi')->insert([
            ['transaction_at' => now(), 'branch_code' => '001', 'branch_name' => 'Cabang Satu',
                'merchant_id' => 'M1', 'kabupaten_code' => 'M1', 'rusun_name' => 'Rusun M1',
                'tid' => 'TID-1', 'tid_qris' => 'QR-1', 'terminal_brand' => 'EDC',
                'payment_method' => 'QRIS', 'transaction_category' => 'NON_TUNAI',
                'amount_tagihan_baru' => 0, 'total_amount' => 100000,
                'petugas_id' => 1, 'petugas_name' => 'Nabila', 'penghuni_name' => 'Budi',
                'unit_no' => 'A-1', 'reference_no' => 'RSI-1', 'catatan' => 'ok',
                'status' => 'SUCCESS', 'created_at' => now(), 'updated_at' => now()],
            ['transaction_at' => now(), 'branch_code' => '001', 'branch_name' => 'Cabang Satu',
                'merchant_id' => 'M1', 'kabupaten_code' => 'M1', 'rusun_name' => 'Rusun M1',
                'tid' => 'TID-1', 'tid_qris' => null, 'terminal_brand' => 'EDC',
                'payment_method' => 'CASH', 'transaction_category' => 'TUNAI',
                'amount_tagihan_baru' => 0, 'total_amount' => 50000,
                'petugas_id' => 1, 'petugas_name' => 'Nabila', 'penghuni_name' => 'Budi',
                'unit_no' => 'A-1', 'reference_no' => 'RSI-2', 'catatan' => null,
                'status' => 'FAILED', 'created_at' => now(), 'updated_at' => now()],
        ]);

        $rows = (new BillingHunianReportModule())->baseQuery()->orderBy('h.id')->get();

        $this->assertSame('QRIS', $rows[0]->payment_method);
        $this->assertSame('Non Tunai', $rows[0]->transaction_category);
        $this->assertSame('Berhasil', $rows[0]->status);

        $this->assertSame('Tunai', $rows[1]->payment_method);
        $this->assertSame('Tunai', $rows[1]->transaction_category);
        $this->assertSame('Gagal', $rows[1]->status);
    }
}
