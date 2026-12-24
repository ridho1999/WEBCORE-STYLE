<?php

namespace CoreBank\Master\Modules\Base;

use CoreBank\Master\Modules\Base\Models\BusinessType;
use CoreBank\Master\Modules\Base\Models\BusinessTypeTax;
use CoreBank\Master\Modules\Contracts\ModuleContract;
use Illuminate\Database\Eloquent\Builder;

/**
 * Padanan bersih dari PajakRef/BusinessTypeTaxRef/reff_business_type_tax
 * di project lama — persentase pajak per jenis usaha (FK wajib ke
 * BusinessTypeModule yang dibangun lebih dulu di Batch A).
 */
class PajakModule implements ModuleContract
{
    public function key(): string
    {
        return 'pajak';
    }

    public function columns(): array
    {
        return [
            ['key' => 'business_type_name', 'label' => 'Jenis Usaha', 'order' => 1, 'format' => null, 'source' => null],
            ['key' => 'tax_prs100', 'label' => 'Pajak (%)', 'order' => 2, 'format' => null, 'source' => null],
            ['key' => 'status', 'label' => 'Status', 'order' => 3, 'format' => null, 'source' => null],
            ['key' => 'created_at', 'label' => 'Dibuat', 'order' => 4, 'format' => 'datetime', 'source' => null],
        ];
    }

    public function baseQuery(): Builder
    {
        return BusinessTypeTax::query();
    }

    public function slots(): array
    {
        return ['header_actions' => [], 'extra_columns' => [], 'extra_filters' => []];
    }

    public function formFields(): array
    {
        return [
            [
                'key' => 'business_type_id',
                'label' => 'Jenis Usaha',
                'type' => 'select',
                'order' => 1,
                'source' => fn () => BusinessType::query()->pluck('name', 'id')->all(),
                'rules' => ['required', 'exists:reff_business_type,id'],
            ],
            ['key' => 'tax_prs100', 'label' => 'Pajak (%)', 'type' => 'text', 'order' => 2, 'rules' => ['required', 'numeric', 'min:0', 'max:100']],
            ['key' => 'status', 'label' => 'Status', 'type' => 'select', 'order' => 3, 'source' => [1 => 'Aktif', 0 => 'Nonaktif'], 'rules' => ['required', 'boolean']],
        ];
    }

    public function filters(): array
    {
        return [
            [
                'key' => 'business_type_id',
                'label' => 'Jenis Usaha',
                'type' => 'select',
                'source' => fn () => BusinessType::query()->pluck('name', 'id')->all(),
            ],
            ['key' => 'status', 'label' => 'Status', 'type' => 'select', 'source' => [1 => 'Aktif', 0 => 'Nonaktif']],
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
