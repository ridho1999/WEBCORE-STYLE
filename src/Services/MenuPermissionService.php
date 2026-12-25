<?php

namespace CoreBank\Master\Services;

use Illuminate\Support\Facades\DB;

class MenuPermissionService
{
    public function canAccess(string $bankCode, string $role, string $moduleKey): bool
    {
        return DB::table('menu_permissions')
            ->where('bank_code', $bankCode)
            ->where('role', $role)
            ->where('module_key', $moduleKey)
            ->where('allowed', true)
            ->exists();
    }

    /**
     * Bulk variant of canAccess() for building a nav/menu over many module
     * keys at once without one exists() query per key. One query regardless
     * of how many keys are passed; an empty array never touches the
     * database.
     *
     * @param  array<int, string>  $moduleKeys
     * @return array<int, string>
     */
    public function allowedKeys(string $bankCode, string $role, array $moduleKeys): array
    {
        if ($moduleKeys === []) {
            return [];
        }

        return DB::table('menu_permissions')
            ->where('bank_code', $bankCode)
            ->where('role', $role)
            ->whereIn('module_key', $moduleKeys)
            ->where('allowed', true)
            ->pluck('module_key')
            ->all();
    }
}
