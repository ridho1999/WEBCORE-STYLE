<?php

namespace CoreBank\Master\Modules\Base;

use CoreBank\Master\Modules\Base\Models\Event;
use CoreBank\Master\Modules\Contracts\ModuleContract;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Padanan dari LaporanStatusTrxReport di project lama — rekap frekuensi dan
 * persentase transaksi per kode respons switching (event.response_uid joined
 * ke responsecode), dibatasi ke responsecode.service_id='0' dan
 * lang IN ('id','in').
 *
 * Catatan:
 * - Agregat (GROUP BY response_uid), tapi TIDAK memakai id sintetis
 *   ROW_NUMBER() seperti modul agregat lain di tier ini -- response_uid itu
 *   sendiri adalah kolom "ID" yang memang dimaksudkan tampil ke user (kode
 *   respons), persis seperti di source lama, bukan sekadar nomor urut
 *   internal. Karena GROUP BY response_uid membuatnya unik per baris, aman
 *   dipakai langsung sebagai id CursorPaginator.
 * - responsecode.response_desc dipakai sebagai padanan kolom `msg` di
 *   source lama (nama kolom beda, makna sama -- tabel responsecode sudah
 *   ada dari grup sebelumnya dengan nama ini, lihat Model ResponseCode).
 * - `action` (dropdown tombol "Detail" terenkripsi) murni UI, tidak dibawa.
 * - Filter merchant-admin row scoping (`$filterMerchantAuth`) di source
 *   lama dibangun tapi baris whereRaw yang memakainya DIKOMENTARI --
 *   artinya scoping itu tidak pernah benar-benar aktif di base query;
 *   konsisten dengan keputusan sebelumnya untuk tidak membawa otorisasi
 *   baris ke tier laporan ini (lihat HunianTransaksi grup 10).
 * - Filter tanggal (startDate/endDate pada event.crtdt) di source lama
 *   betulan dipakai (whereBetween sebelum GROUP BY, membatasi event mana
 *   yang masuk ke agregasi). Namun karena laporan ini agregat + fromSub()
 *   (lihat PumPoscaSummaryModule/SamsatSummaryModule dkk.), outer query
 *   hanya melihat kolom output subquery (id/msg/frek/presentase) --
 *   crtdt tidak ada di situ, dan memasukkannya ke SELECT/GROUP BY
 *   subquery akan merusak agregasi (satu baris per event, bukan lagi per
 *   response_uid). Mekanisme filter generik tier ini (where/whereBetween
 *   langsung ke Builder hasil baseQuery()) tidak bisa menjangkau kolom di
 *   dalam subquery yang sudah di-GROUP BY, jadi filter tanggal ini
 *   TIDAK dibawa -- konsisten dengan filter-mechanism-mismatch yang
 *   sudah ada di grup-grup sebelumnya (bulan/tahun, nilai sentinel '99',
 *   dsb.), meskipun di sini filternya justru yang aktif dipakai legacy.
 */
class StatusTrxReportModule implements ModuleContract
{
    public function key(): string
    {
        return 'laporan_status_trx';
    }

    public function columns(): array
    {
        return [
            ['key' => 'id', 'label' => 'ID', 'order' => 1, 'format' => null, 'source' => null],
            ['key' => 'msg', 'label' => 'Message', 'order' => 2, 'format' => null, 'source' => null],
            ['key' => 'frek', 'label' => 'Frekuensi', 'order' => 3, 'format' => null, 'source' => null],
            ['key' => 'presentase', 'label' => 'Presentase', 'order' => 4, 'format' => 'percent', 'source' => null],
        ];
    }

    public function baseQuery(): Builder
    {
        $sub = DB::table('event')
            ->join('responsecode', 'responsecode.response_uid', '=', 'event.response_uid')
            ->selectRaw('
                responsecode.response_uid as id,
                responsecode.response_desc as msg,
                COUNT(event.response_uid) as frek,
                ROUND(
                    100.0 * COUNT(event.response_uid) / (SELECT COUNT(*) FROM event),
                2) as presentase
            ')
            ->where('responsecode.service_id', '0')
            ->whereIn('responsecode.lang', ['id', 'in'])
            ->groupBy('responsecode.response_uid', 'responsecode.response_desc');

        return Event::query()->fromSub($sub, 'status_trx_summary');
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
        return [
            'create' => false,
            'update' => false,
            'delete' => false,
            'export' => false,
            'import' => false,
        ];
    }

    public function customActions(): array
    {
        return [];
    }
}
