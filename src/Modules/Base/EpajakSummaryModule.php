<?php

namespace CoreBank\Master\Modules\Base;

use CoreBank\Master\Modules\Base\Models\EpajakTransaction;
use CoreBank\Master\Modules\Contracts\ModuleContract;
use Illuminate\Database\Eloquent\Builder;

/**
 * Padanan dari SummaryEpajakSummary di project lama — rekap pokok pajak,
 * opsen, dan jumlah bayar e-pajak per kabupaten/kode daerah.
 *
 * Catatan: project lama memfilter `kalteng_sync_status = 0` (hanya
 * transaksi yang sudah benar-benar tersinkron ke sistem daerah yang
 * dihitung) dan melakukan INNER JOIN ke merchant (tanpa mengekspos kolom
 * apa pun dari merchant) -- efeknya hanya memfilter transaksi dengan mid
 * yang valid/terdaftar. Keduanya diporting persis karena berpengaruh ke
 * hasil agregasi, bukan presentasi.
 *
 * Laporan agregat (GROUP BY per kode daerah) -- id sintetis
 * ROW_NUMBER() OVER (...) + fromSub().
 */
class EpajakSummaryModule implements ModuleContract
{
    public function key(): string
    {
        return 'summary_epajak';
    }

    public function columns(): array
    {
        return [
            ['key' => 'req_kode_daerah', 'label' => 'Kode Kabupaten', 'order' => 1, 'format' => null, 'source' => null],
            ['key' => 'req_kode_daerah_nm', 'label' => 'Nama Kabupaten', 'order' => 2, 'format' => null, 'source' => null],
            ['key' => 'resp_pokok_pajak', 'label' => 'Pokok Pajak', 'order' => 3, 'format' => 'currency', 'source' => null],
            ['key' => 'resp_pokok_opsen', 'label' => 'Pokok Opsen', 'order' => 4, 'format' => 'currency', 'source' => null],
            ['key' => 'resp_jumlah_bayar', 'label' => 'Jumlah Bayar', 'order' => 5, 'format' => 'currency', 'source' => null],
        ];
    }

    public function baseQuery(): Builder
    {
        $sub = EpajakTransaction::query()
            ->from('epajak_transaction as et')
            ->join('merchants as merchant', 'merchant.mid', '=', 'et.mid')
            ->where('et.kalteng_sync_status', '=', 0)
            ->selectRaw("
                ROW_NUMBER() OVER (ORDER BY et.req_kode_daerah) as id,
                et.req_kode_daerah,
                et.req_kode_daerah_nm,
                SUM(et.resp_pokok_pajak) as resp_pokok_pajak,
                SUM(et.resp_pokok_opsen) as resp_pokok_opsen,
                SUM(et.resp_jumlah_bayar) as resp_jumlah_bayar
            ")
            ->groupBy('et.req_kode_daerah', 'et.req_kode_daerah_nm');

        return EpajakTransaction::query()->fromSub($sub, 'epajak_summary');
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
        return [
            ['key' => 'req_kode_daerah', 'label' => 'Kabupaten', 'type' => 'text'],
        ];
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
