<?php

namespace CoreBank\Master\Modules\Base;

use CoreBank\Master\Modules\Base\Models\DeviceBrand;
use CoreBank\Master\Modules\Contracts\ModuleContract;
use Illuminate\Database\Eloquent\Builder;

/**
 * Modul bisnis ketiga MASTER. DeviceBrand sudah ada sebagai model lookup
 * (dipakai DeviceModule::formFields()/filters() lewat pluck('name', 'id')),
 * tapi sampai sebelum modul ini tidak ada jalur CRUD terkelola (audited,
 * tervalidasi) untuk mengisi device_brands — hanya diasumsikan sudah terisi.
 * BrandModule menutup celah itu, mengikuti pola generik yang sama persis
 * dengan MerchantModule/DeviceModule.
 */
class BrandModule implements ModuleContract
{
    public function key(): string
    {
        return 'brand';
    }

    public function columns(): array
    {
        return [
            ['key' => 'name', 'label' => 'Nama Brand', 'order' => 1, 'format' => null, 'source' => null],
            ['key' => 'created_at', 'label' => 'Dibuat', 'order' => 2, 'format' => 'datetime', 'source' => null],
        ];
    }

    public function baseQuery(): Builder
    {
        return DeviceBrand::query();
    }

    public function slots(): array
    {
        return [
            'header_actions' => [],
            'extra_columns' => [],
            'extra_filters' => [],
        ];
    }

    public function formFields(): array
    {
        return [
            [
                'key' => 'name',
                'label' => 'Nama Brand',
                'type' => 'text',
                'order' => 1,
                'rules' => ['required', 'string', 'max:255', 'unique:device_brands,name'],
            ],
        ];
    }

    public function filters(): array
    {
        return [
            [
                'key' => 'name',
                'label' => 'Nama Brand',
                'type' => 'text',
            ],
        ];
    }

    public function actions(): array
    {
        return [
            'create' => true,
            'update' => true,
            'delete' => true,
            // Sengaja false, sama seperti DeviceModule — task ini tidak
            // menyambungkan tombol export/import ke UI mana pun.
            'export' => false,
            'import' => false,
        ];
    }

    public function customActions(): array
    {
        return [];
    }
}
