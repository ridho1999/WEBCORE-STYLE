<?php

namespace CoreBank\Master\Modules\Base;

use CoreBank\Master\Modules\Base\Models\Kota;
use CoreBank\Master\Modules\Base\Models\UptSamsat;
use CoreBank\Master\Modules\Contracts\ModuleContract;
use Illuminate\Database\Eloquent\Builder;

/**
 * Padanan bersih dari UptSamsatRef/reff_upt_samsat di project lama —
 * katalog kantor UPT Samsat, dengan kota opsional (FK ke KotaModule).
 * Disederhanakan: join ke reff_loket_type pada versi lama tidak dibangun
 * di sini.
 */
class UptSamsatModule implements ModuleContract
{
    public function key(): string
    {
        return 'upt_samsat';
    }

    public function columns(): array
    {
        return [
            ['key' => 'upt_samsat_name', 'label' => 'Nama UPT Samsat', 'order' => 1, 'format' => null, 'source' => null],
            ['key' => 'upt_code', 'label' => 'Kode UPT', 'order' => 2, 'format' => null, 'source' => null],
            ['key' => 'kota_name', 'label' => 'Kota', 'order' => 3, 'format' => null, 'source' => null],
            ['key' => 'payment_type', 'label' => 'Jenis Pembayaran', 'order' => 4, 'format' => null, 'source' => null],
            ['key' => 'is_active', 'label' => 'Status', 'order' => 5, 'format' => null, 'source' => null],
            ['key' => 'created_at', 'label' => 'Dibuat', 'order' => 6, 'format' => 'datetime', 'source' => null],
        ];
    }

    public function baseQuery(): Builder
    {
        return UptSamsat::query();
    }

    public function slots(): array
    {
        return ['header_actions' => [], 'extra_columns' => [], 'extra_filters' => []];
    }

    public function formFields(): array
    {
        return [
            ['key' => 'upt_samsat_name', 'label' => 'Nama UPT Samsat', 'type' => 'text', 'order' => 1, 'rules' => ['required', 'string', 'max:255']],
            ['key' => 'upt_code', 'label' => 'Kode UPT', 'type' => 'text', 'order' => 2, 'rules' => ['required', 'string', 'max:50', 'unique:reff_upt_samsat,upt_code']],
            [
                'key' => 'kota_id',
                'label' => 'Kota',
                'type' => 'select',
                'order' => 3,
                'source' => fn () => Kota::query()->pluck('name_kota', 'id')->all(),
                'rules' => ['nullable', 'exists:reff_kota,id'],
            ],
            ['key' => 'payment_type', 'label' => 'Jenis Pembayaran', 'type' => 'text', 'order' => 4, 'rules' => ['nullable', 'string', 'max:100']],
            ['key' => 'is_active', 'label' => 'Status', 'type' => 'select', 'order' => 5, 'source' => [1 => 'Aktif', 0 => 'Nonaktif'], 'rules' => ['required', 'boolean']],
        ];
    }

    public function filters(): array
    {
        return [
            ['key' => 'upt_samsat_name', 'label' => 'Nama UPT Samsat', 'type' => 'text'],
            [
                'key' => 'kota_id',
                'label' => 'Kota',
                'type' => 'select',
                'source' => fn () => Kota::query()->pluck('name_kota', 'id')->all(),
            ],
            ['key' => 'is_active', 'label' => 'Status', 'type' => 'select', 'source' => [1 => 'Aktif', 0 => 'Nonaktif']],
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
