<?php

namespace CoreBank\Master\Modules\Base;

use CoreBank\Master\Modules\Base\Models\MembershipPeriod;
use CoreBank\Master\Modules\Base\Models\ParkMembership;
use CoreBank\Master\Modules\Contracts\ModuleContract;
use Illuminate\Database\Eloquent\Builder;

/**
 * Padanan dari park_membership di project lama — pelanggan berlangganan
 * parkir. Sebelum modul ini hanya ParkMembershipReportModule (laporan) yang
 * ada; tidak ada jalur CRUD terkelola untuk mengisi park_membership sendiri.
 * membership_period_id merujuk ke MembershipPeriodModule (park_membership_period).
 */
class ParkMembershipModule implements ModuleContract
{
    public function key(): string
    {
        return 'park_membership';
    }

    public function columns(): array
    {
        return [
            ['key' => 'member_name', 'label' => 'Nama Member', 'order' => 1, 'format' => null, 'source' => null],
            ['key' => 'membership_period_id', 'label' => 'Periode', 'order' => 2, 'format' => null, 'source' => null],
            ['key' => 'created_at', 'label' => 'Dibuat', 'order' => 3, 'format' => 'datetime', 'source' => null],
        ];
    }

    public function baseQuery(): Builder
    {
        return ParkMembership::query();
    }

    public function slots(): array
    {
        return ['header_actions' => [], 'extra_columns' => [], 'extra_filters' => []];
    }

    public function formFields(): array
    {
        return [
            ['key' => 'member_name', 'label' => 'Nama Member', 'type' => 'text', 'order' => 1, 'rules' => ['required', 'string', 'max:255']],
            [
                'key' => 'membership_period_id',
                'label' => 'Periode',
                'type' => 'select',
                'order' => 2,
                'source' => fn () => MembershipPeriod::query()->pluck('period_count', 'id')->map(fn ($count) => "{$count} Bulan")->all(),
                'rules' => ['nullable', 'exists:park_membership_period,id'],
            ],
        ];
    }

    public function filters(): array
    {
        return [
            ['key' => 'member_name', 'label' => 'Nama Member', 'type' => 'text'],
            [
                'key' => 'membership_period_id',
                'label' => 'Periode',
                'type' => 'select',
                'source' => fn () => MembershipPeriod::query()->pluck('period_count', 'id')->map(fn ($count) => "{$count} Bulan")->all(),
            ],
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
