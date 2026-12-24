<?php

namespace CoreBank\Master\Modules\Base;

use CoreBank\Master\Modules\Base\Models\Transaction;
use CoreBank\Master\Modules\Contracts\ModuleContract;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Padanan dari LaporanRekapTrxReport di project lama — rekap jumlah transaksi
 * per jenis (berhasil/gagal/pending/batal/persentase), dikelompokkan dari
 * `service.service_group` ('antarbank'/'transfer' digabung jadi 'trf').
 *
 * Catatan teknis: ini laporan agregat (GROUP BY), tidak punya `id` alami per
 * baris seperti tabel biasa — padahal CursorPaginator (lihat
 * src/Pagination/CursorPaginator.php) SELALU mengurutkan & memfilter lewat
 * kolom `id`. Solusinya: bungkus query agregat sebagai subquery (fromSub)
 * dan tambahkan id sintetis lewat ROW_NUMBER() OVER (...) di lapisan dalam —
 * supaya WHERE id > :cursor di lapisan luar (yang ditambahkan CursorPaginator)
 * tetap valid secara SQL (window function tidak boleh dipakai langsung di
 * WHERE pada level SELECT yang sama). Aksi HTML (tombol "Detail"/"Detail
 * Gagal") di project lama sengaja tidak diporting — read-only murni,
 * mengikuti pola AuditTrailModule/TransactionReportModule.
 */
class RekapTrxReportModule implements ModuleContract
{
    public function key(): string
    {
        return 'laporan_rekap_trx';
    }

    public function columns(): array
    {
        return [
            ['key' => 'jenis_transaksi', 'label' => 'Jenis Transaksi', 'order' => 1, 'format' => null, 'source' => null],
            ['key' => 'berhasil', 'label' => 'Berhasil', 'order' => 2, 'format' => null, 'source' => null],
            ['key' => 'gagal', 'label' => 'Gagal', 'order' => 3, 'format' => null, 'source' => null],
            ['key' => 'pending', 'label' => 'Pending', 'order' => 4, 'format' => null, 'source' => null],
            ['key' => 'batal', 'label' => 'Batal', 'order' => 5, 'format' => null, 'source' => null],
            ['key' => 'total', 'label' => 'Total', 'order' => 6, 'format' => null, 'source' => null],
            ['key' => 'prosentase_keberhasilan', 'label' => 'Persentase', 'order' => 7, 'format' => null, 'source' => null],
        ];
    }

    public function baseQuery(): Builder
    {
        $jenisTransaksi = "(CASE WHEN s.service_group IN ('antarbank', 'transfer') THEN 'trf' ELSE s.service_group END)";

        $sub = DB::table('transaction as t')
            ->join('service as s', 't.service_id', '=', 's.service_id')
            ->selectRaw("
                ROW_NUMBER() OVER (ORDER BY {$jenisTransaksi}) as id,
                {$jenisTransaksi} as jenis_transaksi,
                COUNT(t.transaction_id) as total,
                COUNT(CASE WHEN t.transaction_status_id = 0 THEN 1 END) as berhasil,
                COUNT(CASE WHEN t.transaction_status_id IN (1, 10) THEN 1 END) as gagal,
                COUNT(CASE WHEN t.transaction_status_id IN (2, 4) THEN 1 END) as pending,
                COUNT(CASE WHEN t.transaction_status_id = 3 THEN 1 END) as batal,
                CAST(COUNT(CASE WHEN t.transaction_status_id = 0 THEN 1 END) AS FLOAT) * 100 / COUNT(t.transaction_id) as prosentase_keberhasilan
            ")
            ->groupByRaw($jenisTransaksi);

        return Transaction::query()->fromSub($sub, 'rekap_trx');
    }

    public function slots(): array
    {
        return ['header_actions' => [], 'extra_columns' => [], 'extra_filters' => []];
    }

    public function formFields(): array
    {
        return [];
    }

    public function filters(): array
    {
        return [];
    }

    public function actions(): array
    {
        return ['create' => false, 'update' => false, 'delete' => false, 'export' => false, 'import' => false];
    }

    public function customActions(): array
    {
        return [];
    }
}
