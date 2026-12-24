<?php

namespace CoreBank\Master\Modules\Base;

use CoreBank\Master\Modules\Base\Models\RewardType;
use CoreBank\Master\Modules\Contracts\ModuleContract;
use Illuminate\Database\Eloquent\Builder;

/**
 * Padanan bersih dari RewardRef/reff_reward_type di project lama — katalog
 * jenis reward beserta persentasenya.
 */
class RewardModule implements ModuleContract
{
    public function key(): string
    {
        return 'reward';
    }

    public function columns(): array
    {
        return [
            ['key' => 'name', 'label' => 'Nama Reward', 'order' => 1, 'format' => null, 'source' => null],
            ['key' => 'percentage', 'label' => 'Persentase Reward (%)', 'order' => 2, 'format' => null, 'source' => null],
            ['key' => 'created_at', 'label' => 'Dibuat', 'order' => 3, 'format' => 'datetime', 'source' => null],
        ];
    }

    public function baseQuery(): Builder
    {
        return RewardType::query();
    }

    public function slots(): array
    {
        return ['header_actions' => [], 'extra_columns' => [], 'extra_filters' => []];
    }

    public function formFields(): array
    {
        return [
            ['key' => 'name', 'label' => 'Nama Reward', 'type' => 'text', 'order' => 1, 'rules' => ['required', 'string', 'max:255', 'unique:reff_reward_type,name']],
            ['key' => 'percentage', 'label' => 'Persentase Reward (%)', 'type' => 'text', 'order' => 2, 'rules' => ['required', 'numeric', 'min:0', 'max:100']],
        ];
    }

    public function filters(): array
    {
        return [
            ['key' => 'name', 'label' => 'Nama Reward', 'type' => 'text'],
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
