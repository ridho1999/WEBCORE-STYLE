<?php

namespace CoreBank\Master\Modules\Base;

use CoreBank\Master\Modules\Base\Models\WasteMemberType;
use CoreBank\Master\Modules\Contracts\ModuleContract;
use Illuminate\Database\Eloquent\Builder;

/**
 * Padanan bersih dari WasteTypeRef/reff_waste_member_type di project lama —
 * katalog jenis anggota bank sampah. WasteMemberRef (anggota per merchant)
 * tidak dibangun di batch ini karena transaksional.
 */
class WasteTypeModule implements ModuleContract
{
    public function key(): string
    {
        return 'waste_type';
    }

    public function columns(): array
    {
        return [
            ['key' => 'keterangan', 'label' => 'Keterangan', 'order' => 1, 'format' => null, 'source' => null],
            ['key' => 'is_active', 'label' => 'Status', 'order' => 2, 'format' => null, 'source' => null],
            ['key' => 'created_at', 'label' => 'Dibuat', 'order' => 3, 'format' => 'datetime', 'source' => null],
        ];
    }

    public function baseQuery(): Builder
    {
        return WasteMemberType::query();
    }

    public function slots(): array
    {
        return ['header_actions' => [], 'extra_columns' => [], 'extra_filters' => []];
    }

    public function formFields(): array
    {
        return [
            ['key' => 'keterangan', 'label' => 'Keterangan', 'type' => 'text', 'order' => 1, 'rules' => ['required', 'string', 'max:255', 'unique:reff_waste_member_type,keterangan']],
            ['key' => 'is_active', 'label' => 'Status', 'type' => 'select', 'order' => 2, 'source' => [1 => 'Aktif', 0 => 'Nonaktif'], 'rules' => ['required', 'boolean']],
        ];
    }

    public function filters(): array
    {
        return [
            ['key' => 'keterangan', 'label' => 'Keterangan', 'type' => 'text'],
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
