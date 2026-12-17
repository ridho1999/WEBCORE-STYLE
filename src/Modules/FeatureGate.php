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
}
