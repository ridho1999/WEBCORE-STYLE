<?php

namespace CoreBank\Master\Modules\Base;

use CoreBank\Master\Modules\Base\Models\Toko;
use CoreBank\Master\Modules\Contracts\ModuleContract;
use Illuminate\Database\Eloquent\Builder;

/**
 * Padanan dari toko di project lama — petak/kios di dalam sebuah pasar.
 * mid merujuk ke merchants.mid longgar (bukan FK sungguhan), sama seperti
 * pola merchant_mid di DeviceModule.
 */
class TokoModule implements ModuleContract
{
    public function key(): string
    {
        return 'toko';
    }

    public function columns(): array
    {
        return [
            ['key' => 'toko_nm', 'label' => 'Nama Toko', 'order' => 1, 'format' => null, 'source' => null],
            ['key' => 'mid', 'label' => 'Merchant MID', 'order' => 2, 'format' => null, 'source' => null],
            ['key' => 'created_at', 'label' => 'Dibuat', 'order' => 3, 'format' => 'datetime', 'source' => null],
        ];
    }

    public function baseQuery(): Builder
    {
        return Toko::query();
    }

    public function slots(): array
    {
        return ['header_actions' => [], 'extra_columns' => [], 'extra_filters' => []];
    }

    public function formFields(): array
    {
        return [
            ['key' => 'toko_nm', 'label' => 'Nama Toko', 'type' => 'text', 'order' => 1, 'rules' => ['required', 'string', 'max:255']],
            ['key' => 'mid', 'label' => 'Merchant MID', 'type' => 'text', 'order' => 2, 'rules' => ['nullable', 'string', 'max:255']],
        ];
    }

    public function filters(): array
    {
        return [
            ['key' => 'toko_nm', 'label' => 'Nama Toko', 'type' => 'text'],
            ['key' => 'mid', 'label' => 'Merchant MID', 'type' => 'text'],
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
