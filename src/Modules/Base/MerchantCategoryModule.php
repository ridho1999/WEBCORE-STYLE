<?php

namespace CoreBank\Master\Modules\Base;

use CoreBank\Master\Modules\Base\Models\MerchantCategory;
use CoreBank\Master\Modules\Contracts\ModuleContract;
use Illuminate\Database\Eloquent\Builder;

/**
 * Padanan bersih dari MerchantCategoryRef/merchant_category di project
 * lama — katalog kategori merchant beserta kode dan MDR standarnya. Berbeda
 * dari BusinessTypeRef (jenis usaha); ini kategori klasifikasi merchant.
 */
class MerchantCategoryModule implements ModuleContract
{
    public function key(): string
    {
        return 'merchant_category';
    }

    public function columns(): array
    {
        return [
            ['key' => 'category_code', 'label' => 'Kode', 'order' => 1, 'format' => null, 'source' => null],
            ['key' => 'category_nm', 'label' => 'Nama Kategori', 'order' => 2, 'format' => null, 'source' => null],
            ['key' => 'category_mdr', 'label' => 'MDR (%)', 'order' => 3, 'format' => null, 'source' => null],
            ['key' => 'is_active', 'label' => 'Status', 'order' => 4, 'format' => null, 'source' => null],
            ['key' => 'created_at', 'label' => 'Dibuat', 'order' => 5, 'format' => 'datetime', 'source' => null],
        ];
    }

    public function baseQuery(): Builder
    {
        return MerchantCategory::query();
    }

    public function slots(): array
    {
        return ['header_actions' => [], 'extra_columns' => [], 'extra_filters' => []];
    }

    public function formFields(): array
    {
        return [
            ['key' => 'category_code', 'label' => 'Kode', 'type' => 'text', 'order' => 1, 'rules' => ['required', 'string', 'max:50', 'unique:merchant_category,category_code']],
            ['key' => 'category_nm', 'label' => 'Nama Kategori', 'type' => 'text', 'order' => 2, 'rules' => ['required', 'string', 'max:255']],
            ['key' => 'category_mdr', 'label' => 'MDR (%)', 'type' => 'text', 'order' => 3, 'rules' => ['required', 'numeric', 'min:0', 'max:100']],
            ['key' => 'is_active', 'label' => 'Status', 'type' => 'select', 'order' => 4, 'source' => [1 => 'Aktif', 0 => 'Nonaktif'], 'rules' => ['required', 'boolean']],
        ];
    }

    public function filters(): array
    {
        return [
            ['key' => 'category_nm', 'label' => 'Nama Kategori', 'type' => 'text'],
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
