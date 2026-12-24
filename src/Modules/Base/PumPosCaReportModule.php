<?php

namespace CoreBank\Master\Modules\Base;

use CoreBank\Master\Modules\Base\Models\PosReward;
use CoreBank\Master\Modules\Contracts\ModuleContract;
use Illuminate\Database\Eloquent\Builder;

/**
 * Padanan dari LaporanPumPosCaReport di project lama — rincian reward
 * "PUM POSCa" (reward_type_id = 2, level kasir) per baris
 * pos_reward_detail.
 *
 * total_cashier dihitung lewat window function persis seperti legacy:
 * jumlah baris kasir (bukan parent) di bawah pos_reward yang sama,
 * dikurangi 1 baris parent-nya sendiri -- hanya berlaku untuk baris
 * parent (cashier_id null, name tidak null), selain itu null. Ini logic
 * bisnis riil (bukan presentasi), diporting apa adanya.
 *
 * `date` diekspos sebagai nilai date mentah dari pos_reward (bukan string
 * "Month YYYY" hasil TO_CHAR Postgres di formatRow() legacy -- itu murni
 * presentasi). account_number dan note juga diekspos mentah, tanpa
 * substitusi '-' untuk nilai kosong (presentasi juga).
 *
 * `is_closed = true` dan `reward_type_id = 2` adalah filter struktural di
 * base query legacy -- diporting sebagai WHERE tetap, bukan filters().
 *
 * Per baris (bukan agregat): `prd.id` langsung dipakai sebagai id
 * CursorPaginator.
 */
class PumPosCaReportModule implements ModuleContract
{
    public function key(): string
    {
        return 'laporan_pum_posca';
    }

    public function columns(): array
    {
        return [
            ['key' => 'name', 'label' => 'Nama Merchant/Kasir', 'order' => 1, 'format' => null, 'source' => null],
            ['key' => 'total_cashier', 'label' => 'Total Kasir', 'order' => 2, 'format' => null, 'source' => null],
            ['key' => 'mid', 'label' => 'ID Merchant', 'order' => 3, 'format' => null, 'source' => null],
            ['key' => 'account_number', 'label' => 'Nomor Rekening', 'order' => 4, 'format' => null, 'source' => null],
            ['key' => 'date', 'label' => 'Bulan', 'order' => 5, 'format' => 'date', 'source' => null],
            ['key' => 'amount', 'label' => 'Nominal Transaksi', 'order' => 6, 'format' => 'currency', 'source' => null],
            ['key' => 'amount_accumulation', 'label' => 'Akumulasi Transaksi', 'order' => 7, 'format' => 'currency', 'source' => null],
            ['key' => 'reward_percentage', 'label' => '% Reward', 'order' => 8, 'format' => 'percent', 'source' => null],
            ['key' => 'reward_amount', 'label' => 'Reward', 'order' => 9, 'format' => 'currency', 'source' => null],
            ['key' => 'tax_amount', 'label' => 'Pajak', 'order' => 10, 'format' => 'currency', 'source' => null],
            ['key' => 'nett_reward', 'label' => 'Reward Bersih', 'order' => 11, 'format' => 'currency', 'source' => null],
            ['key' => 'note', 'label' => 'Tanggal Pembukuan Reward', 'order' => 12, 'format' => null, 'source' => null],
        ];
    }

    public function baseQuery(): Builder
    {
        return PosReward::query()
            ->from('pos_reward as pr')
            ->leftJoin('pos_reward_detail as prd', 'prd.pos_reward_id', '=', 'pr.id')
            ->where('pr.is_closed', true)
            ->where('pr.reward_type_id', 2)
            ->selectRaw('
                prd.id as id,
                prd.name,
                (CASE
                    WHEN prd.cashier_id IS NULL AND prd.name IS NOT NULL
                    THEN (COUNT(prd.id) OVER (PARTITION BY pr.id) - 1)
                    ELSE NULL
                END) as total_cashier,
                pr.mid,
                prd.account_number,
                pr.date,
                prd.amount,
                prd.amount_accumulation,
                (prd.reward_percentage * 100) as reward_percentage,
                prd.reward_amount,
                prd.tax_amount,
                prd.nett_reward,
                pr.note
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
