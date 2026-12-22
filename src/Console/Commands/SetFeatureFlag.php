<?php

namespace CoreBank\Master\Console\Commands;

use CoreBank\Master\Modules\ModuleCatalog;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class SetFeatureFlag extends Command
{
    protected $signature = 'master:set-feature {module} {--active=1}';

    protected $description = 'Activate or deactivate a MASTER module for this bank, then report status to the Portal';

    public function handle(): int
    {
        $module = $this->argument('module');

        if (! array_key_exists($module, ModuleCatalog::registered())) {
            $this->error("Unknown module key [{$module}].\n");

            return self::FAILURE;
        }

        $active = filter_var($this->option('active'), FILTER_VALIDATE_BOOLEAN);
        $now = now();

        // Check-then-write, sengaja bukan updateOrInsert: activated_at hanya diisi
        // saat flag berpindah ke aktif, dan dibiarkan apa adanya saat dinonaktifkan.
        $existing = DB::table('tenant_feature_flags')->where('module_key', $module)->first();

        if ($existing) {
            $changes = ['active' => $active, 'updated_at' => $now];

            if ($active && ! (bool) $existing->active) {
                $changes['activated_at'] = $now;
            }

            DB::table('tenant_feature_flags')->where('module_key', $module)->update($changes);
        } else {
            DB::table('tenant_feature_flags')->insert([
                'module_key' => $module,
                'active' => $active,
                'activated_at' => $active ? $now : null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $this->call('master:report-status');

        return self::SUCCESS;
    }
}
