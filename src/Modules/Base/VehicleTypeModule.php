<?php

namespace CoreBank\Master\Modules\Base;

use CoreBank\Master\Modules\Base\Models\VehicleType;
use CoreBank\Master\Modules\Contracts\ModuleContract;
use Illuminate\Database\Eloquent\Builder;

/**
 * Padanan bersih dari VehicleTypeRef/reff_vehicle_type di project lama —
 * katalog jenis kendaraan. Disederhanakan: VehicleRef (daftar kendaraan per
 * merchant) tidak dibangun di batch ini karena transaksional, bukan referensi
 * murni.
 */
class VehicleTypeModule implements ModuleContract
{
    public function key(): string
    {
        return 'vehicle_type';
    }

    public function columns(): array
    {
        return [
            ['key' => 'name', 'label' => 'Jenis Kendaraan', 'order' => 1, 'format' => null, 'source' => null],
            ['key' => 'is_active', 'label' => 'Status', 'order' => 2, 'format' => null, 'source' => null],
            ['key' => 'created_at', 'label' => 'Dibuat', 'order' => 3, 'format' => 'datetime', 'source' => null],
        ];
    }

    public function baseQuery(): Builder
    {
        return VehicleType::query();
    }

    public function slots(): array
    {
        return ['header_actions' => [], 'extra_columns' => [], 'extra_filters' => []];
    }

    public function formFields(): array
    {
        return [
            ['key' => 'name', 'label' => 'Jenis Kendaraan', 'type' => 'text', 'order' => 1, 'rules' => ['required', 'string', 'max:255', 'unique:reff_vehicle_type,name']],
            ['key' => 'is_active', 'label' => 'Status', 'type' => 'select', 'order' => 2, 'source' => [1 => 'Aktif', 0 => 'Nonaktif'], 'rules' => ['required', 'boolean']],
        ];
    }

    public function filters(): array
    {
        return [
            ['key' => 'name', 'label' => 'Jenis Kendaraan', 'type' => 'text'],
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
