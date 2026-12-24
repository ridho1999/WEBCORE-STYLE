<?php

namespace CoreBank\Master\Modules\Base;

use CoreBank\Master\Modules\Base\Models\BusinessType;
use CoreBank\Master\Modules\Contracts\ModuleContract;
use Illuminate\Database\Eloquent\Builder;

/**
 * Padanan bersih dari BusinessTypeRef/reff_business_type di project lama —
 * katalog jenis usaha merchant beserta persentase MDR (merchant discount
 * rate) standarnya. Murni referensi, tidak ada custom action.
 */
class BusinessTypeModule implements ModuleContract
{
    public function key(): string
    {
        return 'business_type';
    }

    public function columns(): array
    {
        return [
            ['key' => 'name', 'label' => 'Jenis Usaha', 'order' => 1, 'format' => null, 'source' => null],
            ['key' => 'percentage', 'label' => 'MDR (%)', 'order' => 2, 'format' => null, 'source' => null],
            ['key' => 'created_at', 'label' => 'Dibuat', 'order' => 3, 'format' => 'datetime', 'source' => null],
        ];
    }

    public function baseQuery(): Builder
    {
        return BusinessType::query();
    }

    public function slots(): array
    {
        return ['header_actions' => [], 'extra_columns' => [], 'extra_filters' => []];
    }

    public function formFields(): array
    {
        return [
            ['key' => 'name', 'label' => 'Jenis Usaha', 'type' => 'text', 'order' => 1, 'rules' => ['required', 'string', 'max:255', 'unique:reff_business_type,name']],
            ['key' => 'percentage', 'label' => 'MDR (%)', 'type' => 'text', 'order' => 2, 'rules' => ['required', 'numeric', 'min:0', 'max:100']],
        ];
    }

    public function filters(): array
    {
        return [
            ['key' => 'name', 'label' => 'Jenis Usaha', 'type' => 'text'],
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
