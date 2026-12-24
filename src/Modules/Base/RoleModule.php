<?php

namespace CoreBank\Master\Modules\Base;

use CoreBank\Master\Modules\Base\Models\Role;
use CoreBank\Master\Modules\Contracts\ModuleContract;
use Illuminate\Database\Eloquent\Builder;

/**
 * Modul bisnis keempat MASTER. Padanan bersih dari RoleRef/groups_admin di
 * project lama: katalog nama/deskripsi role yang dipakai lintas sistem
 * (menu_permissions.role, dsb) sebagai label, BUKAN mesin permission itu
 * sendiri — pemberian hak akses tetap lewat menu_permissions/menu_privilege,
 * modul ini hanya mengelola daftar role-nya.
 */
class RoleModule implements ModuleContract
{
    public function key(): string
    {
        return 'role';
    }

    public function columns(): array
    {
        return [
            ['key' => 'description', 'label' => 'Role', 'order' => 1, 'format' => null, 'source' => null],
            ['key' => 'is_active', 'label' => 'Status', 'order' => 2, 'format' => null, 'source' => null],
            ['key' => 'created_at', 'label' => 'Dibuat', 'order' => 3, 'format' => 'datetime', 'source' => null],
        ];
    }

    public function baseQuery(): Builder
    {
        return Role::query();
    }

    public function slots(): array
    {
        return [
            'header_actions' => [],
            'extra_columns' => [],
            'extra_filters' => [],
        ];
    }

    public function formFields(): array
    {
        return [
            [
                'key' => 'description',
                'label' => 'Role',
                'type' => 'text',
                'order' => 1,
                'rules' => ['required', 'string', 'max:255'],
            ],
            [
                'key' => 'is_active',
                'label' => 'Status',
                'type' => 'select',
                'order' => 2,
                'source' => [1 => 'Aktif', 0 => 'Nonaktif'],
                'rules' => ['required', 'boolean'],
            ],
        ];
    }

    public function filters(): array
    {
        return [
            [
                'key' => 'is_active',
                'label' => 'Status',
                'type' => 'select',
                'source' => [1 => 'Aktif', 0 => 'Nonaktif'],
            ],
        ];
    }

    public function actions(): array
    {
        return [
            'create' => true,
            'update' => true,
            'delete' => true,
            'export' => false,
            'import' => false,
        ];
    }

    public function customActions(): array
    {
        return [];
    }
}
