<?php

namespace CoreBank\Master\Modules\Base;

use CoreBank\Master\Modules\Base\Models\Kota;
use CoreBank\Master\Modules\Base\Models\ReffSelfAssessmentWhitelist;
use CoreBank\Master\Modules\Contracts\ModuleContract;
use Illuminate\Database\Eloquent\Builder;

/**
 * Padanan dari BaseSelfAssessmentRef di project lama -- whitelist
 * merchant/kota yang berhak pakai self-assessment untuk retribusi
 * Pasar (is_market_active) dan Sampah (is_waste_active).
 */
class SelfAssessmentModule implements ModuleContract
{
    public function key(): string
    {
        return 'self_assessment';
    }

    public function columns(): array
    {
        return [
            ['key' => 'kota_name', 'label' => 'Kota', 'order' => 1, 'format' => null, 'source' => null],
            ['key' => 'mid', 'label' => 'ID Merchant', 'order' => 2, 'format' => null, 'source' => null],
            ['key' => 'is_market_active', 'label' => 'Self-Assessment Pasar', 'order' => 3, 'format' => null, 'source' => null],
            ['key' => 'is_waste_active', 'label' => 'Self-Assessment Sampah', 'order' => 4, 'format' => null, 'source' => null],
        ];
    }

    public function baseQuery(): Builder
    {
        return ReffSelfAssessmentWhitelist::query();
    }

    public function slots(): array
    {
        return ['header_actions' => [], 'extra_columns' => [], 'extra_filters' => []];
    }

    public function formFields(): array
    {
        return [
            [
                'key' => 'kota_id',
                'label' => 'Kota',
                'type' => 'select',
                'order' => 1,
                'source' => fn () => Kota::query()->pluck('name_kota', 'id')->all(),
                'rules' => ['nullable', 'exists:reff_kota,id'],
            ],
            ['key' => 'mid', 'label' => 'ID Merchant', 'type' => 'text', 'order' => 2, 'rules' => ['nullable', 'string', 'max:50']],
            [
                'key' => 'is_market_active',
                'label' => 'Self-Assessment Pasar',
                'type' => 'select',
                'order' => 3,
                'source' => [1 => 'Aktif', 0 => 'Nonaktif'],
                'rules' => ['required', 'boolean'],
            ],
            [
                'key' => 'is_waste_active',
                'label' => 'Self-Assessment Sampah',
                'type' => 'select',
                'order' => 4,
                'source' => [1 => 'Aktif', 0 => 'Nonaktif'],
                'rules' => ['required', 'boolean'],
            ],
        ];
    }

    public function filters(): array
    {
        return [
            [
                'key' => 'kota_id',
                'label' => 'Kota',
                'type' => 'select',
                'source' => fn () => Kota::query()->pluck('name_kota', 'id')->all(),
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
