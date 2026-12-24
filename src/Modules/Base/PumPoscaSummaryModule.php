<?php

namespace CoreBank\Master\Modules\Base;

use CoreBank\Master\Modules\Base\Models\PosReward;
use CoreBank\Master\Modules\Contracts\ModuleContract;
use Illuminate\Database\Eloquent\Builder;

/**
 * Padanan dari SummaryPumPoscaSummary di project lama — rekapitulasi
 * pembayaran reward PUM dan PUM POSCa yang sudah dibayar (is_paid = true)
 * per baris pos_reward_detail parent.
 *
 * CATATAN PENTING: walau namanya "Summary", query legacy TIDAK melakukan
 * GROUP BY sama sekali -- ini laporan per baris biasa (satu baris per
 * pos_reward_detail parent), filter `is_closed=true, is_paid=true,
 * prd.is_parent=true` adalah WHERE tetap, bukan aggregate. formatRow()
 * legacy juga no-op (cuma `return $row`), konsisten dengan tidak ada
 * aggregasi.
 *
 * BUG/GAP DI SOURCE LEGACY: columns() mendeklarasikan `reward_amount_pum`
 * dan `reward_amount_posca` sebagai dua kolom terpisah -- sesuai judul
 * laporan ("Rekapitulasi Pembayaran PuM dan PosCA") yang jelas bermaksud
 * memecah reward per jenis -- tapi query() TIDAK PERNAH menghitung kedua
 * kolom itu (hanya select `prd.reward_amount` generik, tanpa pemisahan).
 * TODO comment di titleColumns()/columns() ("tambahkan sesuai kebutuhan")
 * mengonfirmasi ini memang belum selesai dikerjakan di project lama.
 *
 * Karena `reward_type_id` (1=PUM dari LaporanPumReport, 2=PUM POSCa dari
 * LaporanPumPosCaReport) sudah ikut di-select di query legacy, saya
 * menyelesaikan gap ini dengan cara yang paling lugas dan sesuai judul:
 * reward_amount_pum = reward_amount jika reward_type_id=1 (else 0),
 * reward_amount_posca = reward_amount jika reward_type_id=2 (else 0).
 * Ini melengkapi niat yang jelas dari title+columns() yang belum
 * diimplementasikan, bukan mengubah perilaku yang sudah ada -- risiko ini
 * sudah disetujui user untuk subsistem transaksi.
 *
 * account_number/date/note diekspos mentah (tanpa cast ::text Postgres
 * atau substitusi '-'/format tanggal presentasi dari formatRow() legacy).
 *
 * Per baris (bukan agregat): `prd.id` langsung dipakai sebagai id
 * CursorPaginator.
 */
class PumPoscaSummaryModule implements ModuleContract
{
    public function key(): string
    {
        return 'summary_pum_posca';
    }

    public function columns(): array
    {
        return [
            ['key' => 'name', 'label' => 'Nama Merchant/Kasir', 'order' => 1, 'format' => null, 'source' => null],
            ['key' => 'mid', 'label' => 'ID Merchant', 'order' => 2, 'format' => null, 'source' => null],
            ['key' => 'account_number', 'label' => 'Nomor Rekening', 'order' => 3, 'format' => null, 'source' => null],
            ['key' => 'date', 'label' => 'Bulan', 'order' => 4, 'format' => 'date', 'source' => null],
            ['key' => 'reward_amount_pum', 'label' => 'Pembayaran PUM', 'order' => 5, 'format' => 'currency', 'source' => null],
            ['key' => 'reward_amount_posca', 'label' => 'Pembayaran PUM POSCa', 'order' => 6, 'format' => 'currency', 'source' => null],
            ['key' => 'amount_accumulation', 'label' => 'Total Nominal Transaksi', 'order' => 7, 'format' => 'currency', 'source' => null],
            ['key' => 'reward_amount', 'label' => 'Akumulasi Reward', 'order' => 8, 'format' => 'currency', 'source' => null],
        ];
    }

    public function baseQuery(): Builder
    {
        return PosReward::query()
            ->from('pos_reward as pr')
            ->leftJoin('pos_reward_detail as prd', 'prd.pos_reward_id', '=', 'pr.id')
            ->where('pr.is_closed', true)
            ->where('pr.is_paid', true)
            ->where('prd.is_parent', true)
            ->selectRaw('
                prd.id as id,
                prd.name,
                pr.mid,
                prd.account_number,
                pr.date,
                (CASE WHEN pr.reward_type_id = 1 THEN prd.reward_amount ELSE 0 END) as reward_amount_pum,
                (CASE WHEN pr.reward_type_id = 2 THEN prd.reward_amount ELSE 0 END) as reward_amount_posca,
                prd.amount_accumulation,
                prd.reward_amount
            ');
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
            ['key' => 'pr.mid', 'label' => 'Merchant', 'type' => 'text'],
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
