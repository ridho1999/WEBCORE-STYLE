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
        return [];
    }

    public function filters(): array
    {
        return [];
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
