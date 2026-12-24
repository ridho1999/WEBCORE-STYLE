<?php

namespace CoreBank\Master\Modules\Base;

use CoreBank\Master\Modules\Base\Models\PosReward;
use CoreBank\Master\Modules\Contracts\ModuleContract;
use Illuminate\Database\Eloquent\Builder;

/**
 * Padanan dari LaporanPumReport di project lama — rincian reward "PUM"
 * (reward_type_id = 1, level merchant) per baris pos_reward_detail.
 *
 * columns() yang dideklarasikan di legacy hanya 7 kolom (amount,
 * amount_accumulation, reward_percentage, reward_amount, tax_amount,
 * nett_reward, action) walau query()-nya men-select jauh lebih banyak
 * field (id, pos_reward_id, name, mid, account_number, date, note, dkk).
 * Field tambahan itu ternyata hanya dipakai formatRow() untuk menyusun
 * tombol edit HTML (action) -- begitu action (murni UI) di-drop, semua
 * field pendukungnya ikut tidak relevan. Jadi hanya 6 kolom live yang
 * diporting (action di-drop), mengikuti prinsip "port kontrak yang live".
 *
 * `is_closed = true` dan `reward_type_id = 1` adalah filter struktural di
 * base query legacy (bukan filter yang bisa diubah user) -- diporting
 * langsung sebagai WHERE tetap, bukan sebagai filters().
 *
 * reward_percentage disimpan sebagai pecahan di DB (0.0125 = 1.25%) --
 * dikonversi ke basis persen (*100) di SQL mengikuti legacy, tanpa
 * ROUND() (pembulatan tampilan, bukan makna bisnis).
 *
 * Per baris (bukan agregat): `prd.id` (PK asli pos_reward_detail)
 * langsung dipakai sebagai id CursorPaginator.
 */
class PumReportModule implements ModuleContract
{
    public function key(): string
    {
        return 'laporan_pum';
    }

    public function columns(): array
    {
        return [
            ['key' => 'amount', 'label' => 'Amount', 'order' => 1, 'format' => 'currency', 'source' => null],
            ['key' => 'amount_accumulation', 'label' => 'Amount Accumulation', 'order' => 2, 'format' => 'currency', 'source' => null],
            ['key' => 'reward_percentage', 'label' => 'Reward Percentage', 'order' => 3, 'format' => 'percent', 'source' => null],
            ['key' => 'reward_amount', 'label' => 'Reward Amount', 'order' => 4, 'format' => 'currency', 'source' => null],
            ['key' => 'tax_amount', 'label' => 'Tax Amount', 'order' => 5, 'format' => 'currency', 'source' => null],
            ['key' => 'nett_reward', 'label' => 'Nett Reward', 'order' => 6, 'format' => 'currency', 'source' => null],
        ];
    }

    public function baseQuery(): Builder
    {
        return PosReward::query()
            ->from('pos_reward as pr')
            ->leftJoin('pos_reward_detail as prd', 'prd.pos_reward_id', '=', 'pr.id')
            ->where('pr.is_closed', true)
            ->where('pr.reward_type_id', 1)
            ->selectRaw('
                prd.id as id,
                prd.amount,
                prd.amount_accumulation,
                (prd.reward_percentage * 100) as reward_percentage,
                prd.reward_amount,
                prd.tax_amount,
                prd.nett_reward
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
            // Legacy juga punya filter 'bulan'/'tahun' lewat whereMonth()/
            // whereYear() pada pr.date -- tidak diporting karena
            // TextFilterApplier::apply() di tier ini hanya mendukung
            // equality/like sederhana, bukan ekstraksi bagian tanggal.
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
