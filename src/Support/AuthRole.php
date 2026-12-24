<?php

namespace CoreBank\Master\Support;

/**
 * Menyeragamkan auth()->user()->role jadi string, di satu tempat.
 *
 * Bug pra-eksisting ditemukan 2026-12-25: beberapa titik di proyek ini
 * (CheckModulePermission middleware, route /modules/{key} di
 * MasterServiceProvider) langsung memakai auth()->user()?->role sebagai
 * string. Itu valid untuk Authenticatable yang mengekspos role sebagai
 * kolom/properti string langsung, TAPI
 * CoreBank\Master\Modules\Base\Models\User::role() sendiri adalah relasi
 * Eloquent BelongsTo -- jadi pada model User itu, ->role mengembalikan
 * objek Role (bukan string), yang berujung TypeError fatal di
 * MenuPermissionService::canAccess(string $role, ...)/ModuleFilterBar's
 * typed `string $role` property untuk SETIAP request yang diotentikasi
 * lewat model User itu.
 *
 * Diperbaiki secara defensif (duck typing ->description), bukan dengan
 * mengubah User/Role, karena baik middleware maupun route ini tidak boleh
 * berasumsi Authenticatable milik host app itu Eloquent sama sekali --
 * host app lain yang Authenticatable-nya sudah mengekspos role sebagai
 * string tidak terpengaruh.
 */
class AuthRole
{
    public static function resolve(mixed $role): ?string
    {
        if (is_object($role)) {
            return isset($role->description) ? (string) $role->description : null;
        }

        return $role !== null ? (string) $role : null;
    }
}
