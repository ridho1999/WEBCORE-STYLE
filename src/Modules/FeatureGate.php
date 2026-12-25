<?php

namespace CoreBank\Master\Modules;

use Illuminate\Support\Facades\DB;

class FeatureGate
{
    public function isActive(string $moduleKey): bool
    {
        return DB::table('tenant_feature_flags')
            ->where('module_key', $moduleKey)
            ->where('active', true)
            ->exists();
    }

    /**
     * Bulk variant of isActive() for building a nav/menu over many module
     * keys at once (e.g. a sidebar over all 70 registered modules) without
     * one exists() query per key. One query regardless of how many keys are
     * passed; an empty array never touches the database.
     *
     * @param  array<int, string>  $moduleKeys
     * @return array<int, string>
     */
    public function activeKeys(array $moduleKeys): array
    {
        if ($moduleKeys === []) {
            return [];
        }

        return DB::table('tenant_feature_flags')
            ->whereIn('module_key', $moduleKeys)
            ->where('active', true)
            ->pluck('module_key')
            ->all();
    }
}
