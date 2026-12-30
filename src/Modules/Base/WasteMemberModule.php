<?php

namespace CoreBank\Master\Modules\Base;

use CoreBank\Master\Modules\Base\Models\WasteMember;
use CoreBank\Master\Modules\Contracts\ModuleContract;
use Illuminate\Database\Eloquent\Builder;

/**
 * Padanan dari waste_member di project lama — anggota/pelanggan retribusi
 * sampah. mid merujuk ke merchants.mid longgar (bukan FK sungguhan), sama
 * seperti pola merchant_mid di DeviceModule.
 */
class WasteMemberModule implements ModuleContract
{
    public function key(): string
    {
        return 'waste_member';
    }

    public function columns(): array
    {
        return [
            ['key' => 'member_nm', 'label' => 'Nama Member', 'order' => 1, 'format' => null, 'source' => null],
            ['key' => 'member_kd', 'label' => 'Kode Member', 'order' => 2, 'format' => null, 'source' => null],
            ['key' => 'mid', 'label' => 'Merchant MID', 'order' => 3, 'format' => null, 'source' => null],
            ['key' => 'created_at', 'label' => 'Dibuat', 'order' => 4, 'format' => 'datetime', 'source' => null],
        ];
    }

    public function baseQuery(): Builder
    {
        return WasteMember::query();
    }

    public function slots(): array
    {
        return ['header_actions' => [], 'extra_columns' => [], 'extra_filters' => []];
    }

    public function formFields(): array
    {
        return [
            ['key' => 'member_nm', 'label' => 'Nama Member', 'type' => 'text', 'order' => 1, 'rules' => ['required', 'string', 'max:255']],
            ['key' => 'member_kd', 'label' => 'Kode Member', 'type' => 'text', 'order' => 2, 'rules' => ['nullable', 'string', 'max:255']],
            ['key' => 'mid', 'label' => 'Merchant MID', 'type' => 'text', 'order' => 3, 'rules' => ['nullable', 'string', 'max:255']],
        ];
    }

    public function filters(): array
    {
        return [
            ['key' => 'member_nm', 'label' => 'Nama Member', 'type' => 'text'],
            ['key' => 'mid', 'label' => 'Merchant MID', 'type' => 'text'],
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
