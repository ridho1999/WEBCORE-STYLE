<?php

namespace CoreBank\Master\Modules\Base;

use CoreBank\Master\Modules\Base\Models\ReffBank;
use CoreBank\Master\Modules\Contracts\ModuleContract;
use Illuminate\Database\Eloquent\Builder;

/**
 * Padanan dari reff_bank — katalog bank tujuan transfer. bank_code adalah
 * primary key manual (bukan auto-increment), berbeda dari mayoritas modul
 * Ref lain di tier ini — lihat CrudActionService::ignoreCurrentRowOnUniqueRule()
 * untuk fix idColumn terkait.
 */
class BankModule implements ModuleContract
{
    public function key(): string
    {
        return 'bank';
    }

    public function columns(): array
    {
        return [
            ['key' => 'bank_code', 'label' => 'Kode Bank', 'order' => 1, 'format' => null, 'source' => null],
            ['key' => 'bank_name', 'label' => 'Nama Bank', 'order' => 2, 'format' => null, 'source' => null],
            ['key' => 'created_at', 'label' => 'Dibuat', 'order' => 3, 'format' => 'datetime', 'source' => null],
        ];
    }

    public function baseQuery(): Builder
    {
        return ReffBank::query();
    }

    public function slots(): array
    {
        return ['header_actions' => [], 'extra_columns' => [], 'extra_filters' => []];
    }

    public function formFields(): array
    {
        return [
            ['key' => 'bank_code', 'label' => 'Kode Bank', 'type' => 'text', 'order' => 1, 'rules' => ['required', 'string', 'max:20', 'unique:reff_bank,bank_code']],
            ['key' => 'bank_name', 'label' => 'Nama Bank', 'type' => 'text', 'order' => 2, 'rules' => ['required', 'string', 'max:255']],
        ];
    }

    public function filters(): array
    {
        return [
            ['key' => 'bank_name', 'label' => 'Nama Bank', 'type' => 'text'],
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
