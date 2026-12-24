<?php

namespace CoreBank\Master\Modules\Base;

use CoreBank\Master\Modules\Base\Models\Kota;
use CoreBank\Master\Modules\Contracts\ModuleContract;
use Illuminate\Database\Eloquent\Builder;

/**
 * Padanan dari KotaRef DAN KabupatenRef di project lama — keduanya baca
 * tabel reff_kota yang sama (kota/kabupaten dicatat di tabel yang sama di
 * schema lama), jadi digabung jadi satu modul, bukan dua modul terpisah
 * untuk tabel yang sama. Join ke reff_province pada versi lama tidak
 * dibangun di sini (disederhanakan).
 */
class KotaModule implements ModuleContract
{
    public function key(): string
    {
        return 'kota';
    }

    public function columns(): array
    {
        return [
            ['key' => 'name_kota', 'label' => 'Nama Kota/Kabupaten', 'order' => 1, 'format' => null, 'source' => null],
            ['key' => 'kode_dati', 'label' => 'Kode Dati', 'order' => 2, 'format' => null, 'source' => null],
            ['key' => 'is_active', 'label' => 'Status', 'order' => 3, 'format' => null, 'source' => null],
            ['key' => 'created_at', 'label' => 'Dibuat', 'order' => 4, 'format' => 'datetime', 'source' => null],
        ];
    }

    public function baseQuery(): Builder
    {
        return Kota::query();
    }

    public function slots(): array
    {
        return ['header_actions' => [], 'extra_columns' => [], 'extra_filters' => []];
    }

    public function formFields(): array
    {
        return [
            ['key' => 'name_kota', 'label' => 'Nama Kota/Kabupaten', 'type' => 'text', 'order' => 1, 'rules' => ['required', 'string', 'max:255', 'unique:reff_kota,name_kota']],
            ['key' => 'kode_dati', 'label' => 'Kode Dati', 'type' => 'text', 'order' => 2, 'rules' => ['nullable', 'string', 'max:20']],
            ['key' => 'is_active', 'label' => 'Status', 'type' => 'select', 'order' => 3, 'source' => [1 => 'Aktif', 0 => 'Nonaktif'], 'rules' => ['required', 'boolean']],
        ];
    }

    public function filters(): array
    {
        return [
            ['key' => 'name_kota', 'label' => 'Nama Kota/Kabupaten', 'type' => 'text'],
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
