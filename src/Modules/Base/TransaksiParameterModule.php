<?php

namespace CoreBank\Master\Modules\Base;

use CoreBank\Master\Modules\Base\Models\TransaksiParameter;
use CoreBank\Master\Modules\Contracts\ModuleContract;
use Illuminate\Database\Eloquent\Builder;

/**
 * Padanan bersih dari TransaksiParameterRef/reff_transaksi_parameter di
 * project lama — parameter fee per jenis transaksi (nominal rupiah, bukan
 * persentase).
 */
class TransaksiParameterModule implements ModuleContract
{
    public function key(): string
    {
        return 'transaksi_parameter';
    }

    public function columns(): array
    {
        return [
            ['key' => 'name_parameter', 'label' => 'Jenis Transaksi', 'order' => 1, 'format' => null, 'source' => null],
            ['key' => 'fee_parameter', 'label' => 'Fee (Rp)', 'order' => 2, 'format' => null, 'source' => null],
            ['key' => 'created_at', 'label' => 'Dibuat', 'order' => 3, 'format' => 'datetime', 'source' => null],
        ];
    }

    public function baseQuery(): Builder
    {
        return TransaksiParameter::query();
    }

    public function slots(): array
    {
        return ['header_actions' => [], 'extra_columns' => [], 'extra_filters' => []];
    }

    public function formFields(): array
    {
        return [
            ['key' => 'name_parameter', 'label' => 'Jenis Transaksi', 'type' => 'text', 'order' => 1, 'rules' => ['required', 'string', 'max:255', 'unique:reff_transaksi_parameter,name_parameter']],
            ['key' => 'fee_parameter', 'label' => 'Fee (Rp)', 'type' => 'text', 'order' => 2, 'rules' => ['required', 'numeric', 'min:0']],
        ];
    }

    public function filters(): array
    {
        return [
            ['key' => 'name_parameter', 'label' => 'Jenis Transaksi', 'type' => 'text'],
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
