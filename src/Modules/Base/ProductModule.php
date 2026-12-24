<?php

namespace CoreBank\Master\Modules\Base;

use CoreBank\Master\Modules\Base\Models\Product;
use CoreBank\Master\Modules\Contracts\ModuleContract;
use Illuminate\Database\Eloquent\Builder;

/**
 * Padanan bersih dari ProductRef/product di project lama — katalog produk
 * beserta nominalnya. Catatan: tabel `product_group` dipakai dobel oleh
 * FeeBasedProductRef dan ReffSekolahRef untuk dua konteks berbeda yang
 * ambigu; keduanya sengaja tidak dibangun di batch ini. Tabel `product` di
 * sini berbeda dan tidak bentrok.
 */
class ProductModule implements ModuleContract
{
    public function key(): string
    {
        return 'product';
    }

    public function columns(): array
    {
        return [
            ['key' => 'product_name', 'label' => 'Nama Produk', 'order' => 1, 'format' => null, 'source' => null],
            ['key' => 'product_nominal', 'label' => 'Nominal (Rp)', 'order' => 2, 'format' => null, 'source' => null],
            ['key' => 'is_active', 'label' => 'Status', 'order' => 3, 'format' => null, 'source' => null],
            ['key' => 'created_at', 'label' => 'Dibuat', 'order' => 4, 'format' => 'datetime', 'source' => null],
        ];
    }

    public function baseQuery(): Builder
    {
        return Product::query();
    }

    public function slots(): array
    {
        return ['header_actions' => [], 'extra_columns' => [], 'extra_filters' => []];
    }

    public function formFields(): array
    {
        return [
            ['key' => 'product_name', 'label' => 'Nama Produk', 'type' => 'text', 'order' => 1, 'rules' => ['required', 'string', 'max:255', 'unique:product,product_name']],
            ['key' => 'product_nominal', 'label' => 'Nominal (Rp)', 'type' => 'text', 'order' => 2, 'rules' => ['required', 'numeric', 'min:0']],
            ['key' => 'is_active', 'label' => 'Status', 'type' => 'select', 'order' => 3, 'source' => [1 => 'Aktif', 0 => 'Nonaktif'], 'rules' => ['required', 'boolean']],
        ];
    }

    public function filters(): array
    {
        return [
            ['key' => 'product_name', 'label' => 'Nama Produk', 'type' => 'text'],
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
