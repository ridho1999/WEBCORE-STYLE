<?php

namespace CoreBank\Master\Modules\Base;

use CoreBank\Master\Modules\Base\Models\ReasonMerchant;
use CoreBank\Master\Modules\Contracts\ModuleContract;
use Illuminate\Database\Eloquent\Builder;

/**
 * Padanan dari ReasonMerchantOpenRef + ReasonMerchantCloseRef di project
 * lama — keduanya baca tabel reff_reason_merchant yang sama, dibedakan
 * hanya oleh kolom `type` ('open'/'close'). Digabung jadi satu modul dengan
 * field `type` sebagai select, bukan dua modul terpisah untuk tabel yang
 * sama.
 */
class ReasonMerchantModule implements ModuleContract
{
    public function key(): string
    {
        return 'reason_merchant';
    }

    public function columns(): array
    {
        return [
            ['key' => 'reason', 'label' => 'Alasan', 'order' => 1, 'format' => null, 'source' => null],
            ['key' => 'type', 'label' => 'Jenis', 'order' => 2, 'format' => null, 'source' => null],
            ['key' => 'is_active', 'label' => 'Status', 'order' => 3, 'format' => null, 'source' => null],
            ['key' => 'created_at', 'label' => 'Dibuat', 'order' => 4, 'format' => 'datetime', 'source' => null],
        ];
    }

    public function baseQuery(): Builder
    {
        return ReasonMerchant::query();
    }

    public function slots(): array
    {
        return ['header_actions' => [], 'extra_columns' => [], 'extra_filters' => []];
    }

    public function formFields(): array
    {
        return [
            ['key' => 'reason', 'label' => 'Alasan', 'type' => 'text', 'order' => 1, 'rules' => ['required', 'string', 'max:255']],
            ['key' => 'type', 'label' => 'Jenis', 'type' => 'select', 'order' => 2, 'source' => ['open' => 'Buka Merchant', 'close' => 'Tutup Merchant'], 'rules' => ['required', 'in:open,close']],
            ['key' => 'is_active', 'label' => 'Status', 'type' => 'select', 'order' => 3, 'source' => [1 => 'Aktif', 0 => 'Nonaktif'], 'rules' => ['required', 'boolean']],
        ];
    }

    public function filters(): array
    {
        return [
            ['key' => 'reason', 'label' => 'Alasan', 'type' => 'text'],
            ['key' => 'type', 'label' => 'Jenis', 'type' => 'select', 'source' => ['open' => 'Buka Merchant', 'close' => 'Tutup Merchant']],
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
