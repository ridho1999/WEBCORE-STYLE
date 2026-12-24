<?php

namespace CoreBank\Master\Modules\Base;

use CoreBank\Master\Modules\Base\Models\InstansiReceiver;
use CoreBank\Master\Modules\Contracts\ModuleContract;
use Illuminate\Database\Eloquent\Builder;

/**
 * Padanan bersih dari InstansiReceiverRef/reff_instansi_receiver di project
 * lama — katalog instansi penerima dana (mis. untuk setoran/retribusi),
 * dengan info rekening tujuan opsional.
 */
class InstansiReceiverModule implements ModuleContract
{
    public function key(): string
    {
        return 'instansi_receiver';
    }

    public function columns(): array
    {
        return [
            ['key' => 'instansi_receiver_name', 'label' => 'Nama Instansi', 'order' => 1, 'format' => null, 'source' => null],
            ['key' => 'account_receiver', 'label' => 'Nama Rekening', 'order' => 2, 'format' => null, 'source' => null],
            ['key' => 'account_no', 'label' => 'No. Rekening', 'order' => 3, 'format' => null, 'source' => null],
            ['key' => 'created_at', 'label' => 'Dibuat', 'order' => 4, 'format' => 'datetime', 'source' => null],
        ];
    }

    public function baseQuery(): Builder
    {
        return InstansiReceiver::query();
    }

    public function slots(): array
    {
        return ['header_actions' => [], 'extra_columns' => [], 'extra_filters' => []];
    }

    public function formFields(): array
    {
        return [
            ['key' => 'instansi_receiver_name', 'label' => 'Nama Instansi', 'type' => 'text', 'order' => 1, 'rules' => ['required', 'string', 'max:255', 'unique:reff_instansi_receiver,instansi_receiver_name']],
            ['key' => 'account_receiver', 'label' => 'Nama Rekening', 'type' => 'text', 'order' => 2, 'rules' => ['nullable', 'string', 'max:255']],
            ['key' => 'account_no', 'label' => 'No. Rekening', 'type' => 'text', 'order' => 3, 'rules' => ['nullable', 'string', 'max:50']],
        ];
    }

    public function filters(): array
    {
        return [
            ['key' => 'instansi_receiver_name', 'label' => 'Nama Instansi', 'type' => 'text'],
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
