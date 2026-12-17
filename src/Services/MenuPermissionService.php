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
}
