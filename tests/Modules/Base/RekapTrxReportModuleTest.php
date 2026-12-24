<?php

namespace CoreBank\Master\Tests\Modules\Base;

use CoreBank\Master\Modules\Base\Models\Service;
use CoreBank\Master\Modules\Base\Models\Transaction;
use CoreBank\Master\Modules\Base\RekapTrxReportModule;
use CoreBank\Master\Tests\TestCase;

class RekapTrxReportModuleTest extends TestCase
{
    public function test_declares_key_columns_and_slots(): void
    {
        $module = new RekapTrxReportModule();

        $this->assertSame('laporan_rekap_trx', $module->key());
        $this->assertSame(
            ['jenis_transaksi', 'berhasil', 'gagal', 'pending', 'batal', 'total', 'prosentase_keberhasilan'],
            array_column($module->columns(), 'key'),
        );
        $this->assertSame(['header_actions', 'extra_columns', 'extra_filters'], array_keys($module->slots()));
    }

    public function test_declares_no_write_actions_and_no_form_fields(): void
    {
        $module = new RekapTrxReportModule();

        $this->assertSame(
            ['create' => false, 'update' => false, 'delete' => false, 'export' => false, 'import' => false],
            $module->actions(),
        );
        $this->assertSame([], $module->formFields());
    }

    public function test_groups_transactions_by_service_group_with_counts(): void
    {
        Service::create(['service_id' => 'SVC-TRF', 'service_group' => 'transfer']);
        Service::create(['service_id' => 'SVC-PAY', 'service_group' => 'payment']);

        // 1 berhasil (status 0) + 1 gagal (status 1) di jenis "trf" (dari service_group 'transfer')
        Transaction::create(['transaction_id' => 'TRX-1', 'service_id' => 'SVC-TRF', 'transaction_time' => now(), 'transaction_status_id' => 0]);
        Transaction::create(['transaction_id' => 'TRX-2', 'service_id' => 'SVC-TRF', 'transaction_time' => now(), 'transaction_status_id' => 1]);
        // 1 berhasil di jenis "payment" (service_group dipakai apa adanya)
        Transaction::create(['transaction_id' => 'TRX-3', 'service_id' => 'SVC-PAY', 'transaction_time' => now(), 'transaction_status_id' => 0]);

        $rows = (new RekapTrxReportModule())->baseQuery()->orderBy('jenis_transaksi')->get();

        $this->assertCount(2, $rows);

        $payment = $rows->firstWhere('jenis_transaksi', 'payment');
        $this->assertSame(1, (int) $payment->total);
        $this->assertSame(1, (int) $payment->berhasil);
        $this->assertSame(0, (int) $payment->gagal);

        $trf = $rows->firstWhere('jenis_transaksi', 'trf');
        $this->assertSame(2, (int) $trf->total);
        $this->assertSame(1, (int) $trf->berhasil);
        $this->assertSame(1, (int) $trf->gagal);
        $this->assertSame(50.0, (float) $trf->prosentase_keberhasilan);
    }

    public function test_rows_carry_a_synthetic_sequential_id_for_cursor_pagination(): void
    {
        Service::create(['service_id' => 'SVC-TRF', 'service_group' => 'transfer']);
        Service::create(['service_id' => 'SVC-PAY', 'service_group' => 'payment']);
        Transaction::create(['transaction_id' => 'TRX-1', 'service_id' => 'SVC-TRF', 'transaction_time' => now(), 'transaction_status_id' => 0]);
        Transaction::create(['transaction_id' => 'TRX-2', 'service_id' => 'SVC-PAY', 'transaction_time' => now(), 'transaction_status_id' => 0]);

        $query = (new RekapTrxReportModule())->baseQuery();

        // Sama seperti yang dilakukan CursorPaginator: order by id, filter id > cursor.
        $ids = $query->orderBy('id')->pluck('id')->all();

        $this->assertSame([1, 2], array_map('intval', $ids));
    }
}
