<?php

namespace CoreBank\Master\Modules\Base;

use CoreBank\Master\Modules\Base\Models\FeeBased;
use CoreBank\Master\Modules\Contracts\ModuleContract;
use Illuminate\Database\Eloquent\Builder;

/**
 * Padanan bersih dari FeebasedRef/reff_fee_based di project lama — katalog
 * jenis layanan fee-based beserta persentase fee-nya.
 */
class FeeBasedModule implements ModuleContract
{
    public function key(): string
    {
        return 'feebased';
    }

    public function columns(): array
    {
        return [
            ['key' => 'name', 'label' => 'Nama', 'order' => 1, 'format' => null, 'source' => null],
            ['key' => 'percentage', 'label' => 'Persentase (%)', 'order' => 2, 'format' => null, 'source' => null],
            ['key' => 'created_at', 'label' => 'Dibuat', 'order' => 3, 'format' => 'datetime', 'source' => null],
        ];
    }

    public function baseQuery(): Builder
    {
        return FeeBased::query();
    }

    public function slots(): array
    {
        return ['header_actions' => [], 'extra_columns' => [], 'extra_filters' => []];
    }

    public function formFields(): array
    {
        return [
            ['key' => 'name', 'label' => 'Nama', 'type' => 'text', 'order' => 1, 'rules' => ['required', 'string', 'max:255', 'unique:reff_fee_based,name']],
            ['key' => 'percentage', 'label' => 'Persentase (%)', 'type' => 'text', 'order' => 2, 'rules' => ['required', 'numeric', 'min:0', 'max:100']],
        ];
    }

    public function filters(): array
    {
        return [
            ['key' => 'name', 'label' => 'Nama', 'type' => 'text'],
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
