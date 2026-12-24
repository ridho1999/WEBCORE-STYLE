<?php

namespace CoreBank\Master\Modules\Base;

use CoreBank\Master\Modules\Base\Models\MembershipPeriod;
use CoreBank\Master\Modules\Contracts\ModuleContract;
use Illuminate\Database\Eloquent\Builder;

/**
 * Padanan bersih dari MembershipPeriodRef/park_membership_period di project
 * lama — katalog pilihan periode keanggotaan parkir (mis. 1/3/6/12 bulan).
 * Sengaja terpisah dari ParkMembershipRef (data keanggotaan per merchant,
 * transaksional, tidak dibangun di batch ini).
 */
class MembershipPeriodModule implements ModuleContract
{
    public function key(): string
    {
        return 'membership_period';
    }

    public function columns(): array
    {
        return [
            ['key' => 'period_count', 'label' => 'Jumlah Periode (Bulan)', 'order' => 1, 'format' => null, 'source' => null],
            ['key' => 'is_active', 'label' => 'Status', 'order' => 2, 'format' => null, 'source' => null],
            ['key' => 'created_at', 'label' => 'Dibuat', 'order' => 3, 'format' => 'datetime', 'source' => null],
        ];
    }

    public function baseQuery(): Builder
    {
        return MembershipPeriod::query();
    }

    public function slots(): array
    {
        return ['header_actions' => [], 'extra_columns' => [], 'extra_filters' => []];
    }

    public function formFields(): array
    {
        return [
            ['key' => 'period_count', 'label' => 'Jumlah Periode (Bulan)', 'type' => 'text', 'order' => 1, 'rules' => ['required', 'integer', 'min:1', 'unique:park_membership_period,period_count']],
            ['key' => 'is_active', 'label' => 'Status', 'type' => 'select', 'order' => 2, 'source' => [1 => 'Aktif', 0 => 'Nonaktif'], 'rules' => ['required', 'boolean']],
        ];
    }

    public function filters(): array
    {
        return [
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
