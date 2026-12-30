<?php

namespace CoreBank\Master\Modules\Base;

use CoreBank\Master\Modules\Base\Models\FeeBased;
use CoreBank\Master\Modules\Base\Models\ProductGroup;
use CoreBank\Master\Modules\Base\Models\ReffFeeBasedProduct;
use CoreBank\Master\Modules\Contracts\ModuleContract;
use Illuminate\Database\Eloquent\Builder;

/**
 * Padanan dari reff_fee_based_product — baris per (product_group_id,
 * fee_based_id) dipakai FeeBasedProductRef untuk pivot nominal/persentase
 * fee. Disederhanakan: kolom tampilan tidak join ke product_group/reff_fee_based
 * (hanya dropdown pilihan di form), sama seperti pola modul Ref lain di tier
 * ini yang menandai dirinya "simplified".
 */
class FeebasedProductModule implements ModuleContract
{
    public function key(): string
    {
        return 'feebased_product';
    }

    public function columns(): array
    {
        return [
            ['key' => 'product_group_id', 'label' => 'Grup Produk', 'order' => 1, 'format' => null, 'source' => null],
            ['key' => 'fee_based_id', 'label' => 'Fee-Based', 'order' => 2, 'format' => null, 'source' => null],
            ['key' => 'is_percentage', 'label' => 'Tipe Nilai', 'order' => 3, 'format' => null, 'source' => null],
            ['key' => 'value', 'label' => 'Nilai', 'order' => 4, 'format' => null, 'source' => null],
            ['key' => 'created_at', 'label' => 'Dibuat', 'order' => 5, 'format' => 'datetime', 'source' => null],
        ];
    }

    public function baseQuery(): Builder
    {
        return ReffFeeBasedProduct::query();
    }

    public function slots(): array
    {
        return ['header_actions' => [], 'extra_columns' => [], 'extra_filters' => []];
    }

    public function formFields(): array
    {
        return [
            [
                'key' => 'product_group_id',
                'label' => 'Grup Produk',
                'type' => 'select',
                'order' => 1,
                'source' => fn () => ProductGroup::query()->pluck('product_group_name', 'product_group_id')->all(),
                'rules' => ['required', 'exists:product_group,product_group_id'],
            ],
            [
                'key' => 'fee_based_id',
                'label' => 'Fee-Based',
                'type' => 'select',
                'order' => 2,
                'source' => fn () => FeeBased::query()->pluck('name', 'id')->all(),
                'rules' => ['required', 'exists:reff_fee_based,id'],
            ],
            [
                'key' => 'is_percentage',
                'label' => 'Tipe Nilai',
                'type' => 'select',
                'order' => 3,
                'source' => [1 => 'Persentase', 0 => 'Nominal'],
                'rules' => ['required', 'boolean'],
            ],
            ['key' => 'value', 'label' => 'Nilai', 'type' => 'text', 'order' => 4, 'rules' => ['required', 'numeric', 'min:0']],
        ];
    }

    public function filters(): array
    {
        return [
            [
                'key' => 'product_group_id',
                'label' => 'Grup Produk',
                'type' => 'select',
                'source' => fn () => ProductGroup::query()->pluck('product_group_name', 'product_group_id')->all(),
            ],
            [
                'key' => 'fee_based_id',
                'label' => 'Fee-Based',
                'type' => 'select',
                'source' => fn () => FeeBased::query()->pluck('name', 'id')->all(),
            ],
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
