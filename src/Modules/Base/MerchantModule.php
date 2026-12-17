<?php

namespace CoreBank\Master\Modules\Base;

use CoreBank\Master\Modules\Base\Models\Merchant;
use CoreBank\Master\Modules\Contracts\ModuleContract;
use Illuminate\Database\Eloquent\Builder;

class MerchantModule implements ModuleContract
{
    public function key(): string
    {
        return 'merchant';
    }

    public function columns(): array
    {
        return [
            ['key' => 'mid', 'label' => 'MID', 'order' => 1, 'format' => null, 'source' => null],
            ['key' => 'name', 'label' => 'Nama', 'order' => 2, 'format' => null, 'source' => null],
            ['key' => 'status', 'label' => 'Status', 'order' => 3, 'format' => null, 'source' => null],
            ['key' => 'created_at', 'label' => 'Dibuat', 'order' => 4, 'format' => 'datetime', 'source' => null],
        ];
    }

    public function baseQuery(): Builder
    {
        return Merchant::query();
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
                'key' => 'mid',
                'label' => 'MID',
                'type' => 'text',
                'order' => 1,
                'rules' => ['required', 'string', 'max:255', 'unique:merchants,mid'],
            ],
            [
                'key' => 'name',
                'label' => 'Nama',
                'type' => 'text',
                'order' => 2,
                'rules' => ['required', 'string', 'max:255'],
            ],
            [
                'key' => 'status',
                'label' => 'Status',
                'type' => 'select',
                'order' => 3,
                'source' => ['active', 'inactive'],
                'rules' => ['required', 'in:active,inactive'],
            ],
        ];
    }

    public function filters(): array
    {
        return [
            [
                'key' => 'status',
                'label' => 'Status',
                'type' => 'select',
                'source' => ['active', 'inactive'],
            ],
            [
                'key' => 'created_at',
                'label' => 'Dibuat',
                'type' => 'date_range',
            ],
        ];
    }

    public function actions(): array
    {
        return [
            'create' => true,
            'update' => true,
            'delete' => true,
            'export' => true,
            'import' => true,
        ];
    }

    public function customActions(): array
    {
        return [];
    }
}
