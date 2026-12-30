<?php

namespace CoreBank\Master\Modules\Base;

use CoreBank\Master\Modules\Base\Models\ReffGeneral;
use CoreBank\Master\Modules\Contracts\ModuleContract;
use Illuminate\Database\Eloquent\Builder;

/**
 * Padanan dari reff_general di project lama — katalog kategori retribusi.
 * type_retribusi membedakan 'common' (retribusi umum) vs 'noncommon'
 * (retribusi hewan/ternak) — dipakai GeneralSummaryModule/HewanSummaryModule
 * untuk memisahkan ringkasan. general_id adalah primary key manual.
 */
class RetribusiGeneralModule implements ModuleContract
{
    public function key(): string
    {
        return 'retribusi_general';
    }

    public function columns(): array
    {
        return [
            ['key' => 'general_id', 'label' => 'ID', 'order' => 1, 'format' => null, 'source' => null],
            ['key' => 'keterangan', 'label' => 'Keterangan', 'order' => 2, 'format' => null, 'source' => null],
            ['key' => 'type_retribusi', 'label' => 'Tipe Retribusi', 'order' => 3, 'format' => null, 'source' => null],
            ['key' => 'created_at', 'label' => 'Dibuat', 'order' => 4, 'format' => 'datetime', 'source' => null],
        ];
    }

    public function baseQuery(): Builder
    {
        return ReffGeneral::query();
    }

    public function slots(): array
    {
        return ['header_actions' => [], 'extra_columns' => [], 'extra_filters' => []];
    }

    public function formFields(): array
    {
        return [
            ['key' => 'general_id', 'label' => 'ID', 'type' => 'text', 'order' => 1, 'rules' => ['required', 'integer', 'min:1', 'unique:reff_general,general_id']],
            ['key' => 'keterangan', 'label' => 'Keterangan', 'type' => 'text', 'order' => 2, 'rules' => ['required', 'string', 'max:255']],
            [
                'key' => 'type_retribusi',
                'label' => 'Tipe Retribusi',
                'type' => 'select',
                'order' => 3,
                'source' => ['common' => 'Retribusi Umum', 'noncommon' => 'Retribusi Hewan/Ternak'],
                'rules' => ['required', 'in:common,noncommon'],
            ],
        ];
    }

    public function filters(): array
    {
        return [
            ['key' => 'keterangan', 'label' => 'Keterangan', 'type' => 'text'],
            ['key' => 'type_retribusi', 'label' => 'Tipe Retribusi', 'type' => 'select', 'source' => ['common' => 'Retribusi Umum', 'noncommon' => 'Retribusi Hewan/Ternak']],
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
