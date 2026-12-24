<?php

namespace CoreBank\Master\Modules\Base;

use CoreBank\Master\Modules\Base\Models\Cabang;
use CoreBank\Master\Modules\Base\Models\Kota;
use CoreBank\Master\Modules\Contracts\ModuleContract;
use Illuminate\Database\Eloquent\Builder;

/**
 * Padanan bersih dari KodeCabangRef/reff_cabang di project lama — katalog
 * kode cabang bank, dengan kota opsional (FK ke KotaModule yang dibangun
 * lebih dulu di batch ini) dan jenis cabang (select).
 */
class KodeCabangModule implements ModuleContract
{
    public function key(): string
    {
        return 'kode_cabang';
    }

    public function columns(): array
    {
        return [
            ['key' => 'name_cabang', 'label' => 'Nama Cabang', 'order' => 1, 'format' => null, 'source' => null],
            ['key' => 'kode_cabang', 'label' => 'Kode Cabang', 'order' => 2, 'format' => null, 'source' => null],
            ['key' => 'kota_name', 'label' => 'Kota', 'order' => 3, 'format' => null, 'source' => null],
            ['key' => 'jenis_cabang', 'label' => 'Jenis Cabang', 'order' => 4, 'format' => null, 'source' => null],
            ['key' => 'is_active', 'label' => 'Status', 'order' => 5, 'format' => null, 'source' => null],
            ['key' => 'created_at', 'label' => 'Dibuat', 'order' => 6, 'format' => 'datetime', 'source' => null],
        ];
    }

    public function baseQuery(): Builder
    {
        return Cabang::query();
    }

    public function slots(): array
    {
        return ['header_actions' => [], 'extra_columns' => [], 'extra_filters' => []];
    }

    public function formFields(): array
    {
        return [
            ['key' => 'name_cabang', 'label' => 'Nama Cabang', 'type' => 'text', 'order' => 1, 'rules' => ['required', 'string', 'max:255']],
            ['key' => 'kode_cabang', 'label' => 'Kode Cabang', 'type' => 'text', 'order' => 2, 'rules' => ['required', 'string', 'max:50', 'unique:reff_cabang,kode_cabang']],
            [
                'key' => 'kota_id',
                'label' => 'Kota',
                'type' => 'select',
                'order' => 3,
                'source' => fn () => Kota::query()->pluck('name_kota', 'id')->all(),
                'rules' => ['nullable', 'exists:reff_kota,id'],
            ],
            ['key' => 'jenis_cabang', 'label' => 'Jenis Cabang', 'type' => 'select', 'order' => 4, 'source' => ['pusat' => 'Kantor Pusat', 'cabang' => 'Kantor Cabang', 'kas' => 'Kantor Kas'], 'rules' => ['required', 'in:pusat,cabang,kas']],
            ['key' => 'is_active', 'label' => 'Status', 'type' => 'select', 'order' => 5, 'source' => [1 => 'Aktif', 0 => 'Nonaktif'], 'rules' => ['required', 'boolean']],
        ];
    }

    public function filters(): array
    {
        return [
            ['key' => 'name_cabang', 'label' => 'Nama Cabang', 'type' => 'text'],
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
