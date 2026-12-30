<?php

namespace CoreBank\Master\Modules\Base;

use CoreBank\Master\Modules\Base\Models\Cabang;
use CoreBank\Master\Modules\Base\Models\ReffPenalty;
use CoreBank\Master\Modules\Base\Models\ReffRetribution;
use CoreBank\Master\Modules\Contracts\ModuleContract;
use Illuminate\Database\Eloquent\Builder;

/**
 * Dasar bersama PenaltyModule & PenaltyParkModule -- keduanya menunjuk ke
 * tabel fisik reff_penalty yang sama, dibedakan hanya lewat retribution_id
 * (lihat PenaltyModule::retributionIds()), persis padanan BasePenaltyReport
 * vs BasePenaltyParkReport di project lama.
 *
 * PERHATIAN (diwarisi apa adanya dari source lama, bukan desain baru di
 * sini): retribution_id dibandingkan sebagai ANGKA MENTAH (1=parkir,
 * 2/3=umum/hewan), bukan lookup berdasar nama. Ini berarti baris
 * reff_retribution HARUS diseed oleh admin bank dalam urutan: (1) Parkir,
 * (2) Umum, (3) Hewan/Ternak -- auto-increment id akan menentukan
 * kategori mana yang masuk PenaltyModule vs PenaltyParkModule. Tidak ada
 * resolusi berbasis nama di tier ini (future enhancement, bukan cakupan
 * batch ini).
 */
abstract class AbstractPenaltyModule implements ModuleContract
{
    /** @return int[] retribution_id yang termasuk cakupan modul ini */
    abstract protected function retributionIds(): array;

    public function columns(): array
    {
        return [
            ['key' => 'retribution_name', 'label' => 'Kategori Retribusi', 'order' => 1, 'format' => null, 'source' => null],
            ['key' => 'kode_cabang', 'label' => 'Kode Cabang', 'order' => 2, 'format' => null, 'source' => null],
            ['key' => 'is_percentage', 'label' => 'Tipe Nilai', 'order' => 3, 'format' => null, 'source' => null],
            ['key' => 'amount', 'label' => 'Nominal', 'order' => 4, 'format' => 'currency', 'source' => null],
            ['key' => 'percentage', 'label' => 'Persentase', 'order' => 5, 'format' => null, 'source' => null],
            ['key' => 'is_active', 'label' => 'Status', 'order' => 6, 'format' => null, 'source' => null],
        ];
    }

    public function baseQuery(): Builder
    {
        return ReffPenalty::query()->whereIn('retribution_id', $this->retributionIds());
    }

    public function slots(): array
    {
        return ['header_actions' => [], 'extra_columns' => [], 'extra_filters' => []];
    }

    public function formFields(): array
    {
        return [
            [
                'key' => 'retribution_id',
                'label' => 'Kategori Retribusi',
                'type' => 'select',
                'order' => 1,
                'source' => fn () => ReffRetribution::query()->whereIn('id', $this->retributionIds())->pluck('name', 'id')->all(),
                'rules' => ['required', 'exists:reff_retribution,id'],
            ],
            [
                'key' => 'cabang_id',
                'label' => 'Cabang',
                'type' => 'select',
                'order' => 2,
                'source' => fn () => Cabang::query()->pluck('name_cabang', 'id')->all(),
                'rules' => ['nullable', 'exists:reff_cabang,id'],
            ],
            [
                'key' => 'is_percentage',
                'label' => 'Tipe Nilai',
                'type' => 'select',
                'order' => 3,
                'source' => [1 => 'Persentase', 0 => 'Nominal'],
                'rules' => ['required', 'boolean'],
            ],
            ['key' => 'amount', 'label' => 'Nominal', 'type' => 'text', 'order' => 4, 'rules' => ['nullable', 'numeric', 'min:0']],
            ['key' => 'percentage', 'label' => 'Persentase', 'type' => 'text', 'order' => 5, 'rules' => ['nullable', 'numeric', 'min:0', 'max:100']],
            [
                'key' => 'is_active',
                'label' => 'Status',
                'type' => 'select',
                'order' => 6,
                'source' => [1 => 'Aktif', 0 => 'Nonaktif'],
                'rules' => ['required', 'boolean'],
            ],
        ];
    }

    public function filters(): array
    {
        return [
            [
                'key' => 'cabang_id',
                'label' => 'Cabang',
                'type' => 'select',
                'source' => fn () => Cabang::query()->pluck('name_cabang', 'id')->all(),
            ],
            [
                'key' => 'is_active',
                'label' => 'Status',
                'type' => 'select',
                'source' => [1 => 'Aktif', 0 => 'Nonaktif'],
            ],
        ];
    }

    public function actions(): array
    {
        return ['create' => true, 'update' => true, 'delete' => true, 'export' => false, 'import' => false];
    }

    public function customActions(): array
    {
        return [];
    }
}
