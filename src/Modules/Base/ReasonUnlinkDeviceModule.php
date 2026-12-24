<?php

namespace CoreBank\Master\Modules\Base;

use CoreBank\Master\Modules\Base\Models\ReasonDevice;
use CoreBank\Master\Modules\Contracts\ModuleContract;
use Illuminate\Database\Eloquent\Builder;

/**
 * Padanan dari bagian "unlink" ReasonUnlinkDeviceRef/reff_reason_device di
 * project lama. Tabel reff_reason_device dipakai untuk lebih dari satu
 * jenis alasan via kolom `type`; modul ini hanya mengurus baris
 * type='unlink' — baseQuery() memfilternya, dan kolom `type` di DB sudah
 * default 'unlink' supaya baris yang dibuat lewat modul ini otomatis
 * konsisten tanpa perlu form field tersembunyi.
 */
class ReasonUnlinkDeviceModule implements ModuleContract
{
    public function key(): string
    {
        return 'reason_unlink_device';
    }

    public function columns(): array
    {
        return [
            ['key' => 'reason', 'label' => 'Alasan', 'order' => 1, 'format' => null, 'source' => null],
            ['key' => 'is_active', 'label' => 'Status', 'order' => 2, 'format' => null, 'source' => null],
            ['key' => 'created_at', 'label' => 'Dibuat', 'order' => 3, 'format' => 'datetime', 'source' => null],
        ];
    }

    public function baseQuery(): Builder
    {
        return ReasonDevice::query()->where('type', 'unlink');
    }

    public function slots(): array
    {
        return ['header_actions' => [], 'extra_columns' => [], 'extra_filters' => []];
    }

    public function formFields(): array
    {
        return [
            ['key' => 'reason', 'label' => 'Alasan', 'type' => 'text', 'order' => 1, 'rules' => ['required', 'string', 'max:255']],
            ['key' => 'is_active', 'label' => 'Status', 'type' => 'select', 'order' => 2, 'source' => [1 => 'Aktif', 0 => 'Nonaktif'], 'rules' => ['required', 'boolean']],
        ];
    }

    public function filters(): array
    {
        return [
            ['key' => 'reason', 'label' => 'Alasan', 'type' => 'text'],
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
