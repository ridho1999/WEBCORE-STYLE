<?php

namespace CoreBank\Master\Modules\Base;

use CoreBank\Master\Modules\Base\Models\ReffGeneralType;
use CoreBank\Master\Modules\Contracts\ModuleContract;
use Illuminate\Database\Eloquent\Builder;

/**
 * Padanan dari reff_general_type di project lama — katalog jenis/tipe
 * retribusi. Disederhanakan: di fixture schema yang ada, tabel ini berdiri
 * sendiri (tidak ada kolom FK ke reff_general), jadi tidak ada join yang
 * dibangun di sini. general_type_id adalah primary key manual.
 */
class RetribusiGeneralTypeModule implements ModuleContract
{
    public function key(): string
    {
        return 'retribusi_general_type';
    }

    public function columns(): array
    {
        return [
            ['key' => 'general_type_id', 'label' => 'ID', 'order' => 1, 'format' => null, 'source' => null],
            ['key' => 'keterangan', 'label' => 'Keterangan', 'order' => 2, 'format' => null, 'source' => null],
            ['key' => 'created_at', 'label' => 'Dibuat', 'order' => 3, 'format' => 'datetime', 'source' => null],
        ];
    }

    public function baseQuery(): Builder
    {
        return ReffGeneralType::query();
    }

    public function slots(): array
    {
        return ['header_actions' => [], 'extra_columns' => [], 'extra_filters' => []];
    }

    public function formFields(): array
    {
        return [
            ['key' => 'general_type_id', 'label' => 'ID', 'type' => 'text', 'order' => 1, 'rules' => ['required', 'integer', 'min:1', 'unique:reff_general_type,general_type_id']],
            ['key' => 'keterangan', 'label' => 'Keterangan', 'type' => 'text', 'order' => 2, 'rules' => ['required', 'string', 'max:255']],
        ];
    }

    public function filters(): array
    {
        return [
            ['key' => 'keterangan', 'label' => 'Keterangan', 'type' => 'text'],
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
