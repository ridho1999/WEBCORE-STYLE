<?php

namespace CoreBank\Master\Modules\Base;

use CoreBank\Master\Modules\Base\Models\ReasonBilling;
use CoreBank\Master\Modules\Contracts\ModuleContract;
use Illuminate\Database\Eloquent\Builder;

/**
 * Padanan bersih dari ReasonBillingWaiverRef/reff_reason_billing di
 * project lama — katalog alasan pembebasan (waiver) tagihan. Disederhanakan:
 * join ke reff_waiver_type pada versi lama tidak jelas skemanya dan tidak
 * dibangun di sini.
 */
class ReasonBillingWaiverModule implements ModuleContract
{
    public function key(): string
    {
        return 'reason_billing_waiver';
    }

    public function columns(): array
    {
        return [
            ['key' => 'reason_waiver', 'label' => 'Alasan Waiver', 'order' => 1, 'format' => null, 'source' => null],
            ['key' => 'is_active', 'label' => 'Status', 'order' => 2, 'format' => null, 'source' => null],
            ['key' => 'created_at', 'label' => 'Dibuat', 'order' => 3, 'format' => 'datetime', 'source' => null],
        ];
    }

    public function baseQuery(): Builder
    {
        return ReasonBilling::query();
    }

    public function slots(): array
    {
        return ['header_actions' => [], 'extra_columns' => [], 'extra_filters' => []];
    }

    public function formFields(): array
    {
        return [
            ['key' => 'reason_waiver', 'label' => 'Alasan Waiver', 'type' => 'text', 'order' => 1, 'rules' => ['required', 'string', 'max:255', 'unique:reff_reason_billing,reason_waiver']],
            ['key' => 'is_active', 'label' => 'Status', 'type' => 'select', 'order' => 2, 'source' => [1 => 'Aktif', 0 => 'Nonaktif'], 'rules' => ['required', 'boolean']],
        ];
    }

    public function filters(): array
    {
        return [
            ['key' => 'reason_waiver', 'label' => 'Alasan Waiver', 'type' => 'text'],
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
