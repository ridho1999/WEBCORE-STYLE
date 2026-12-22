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
            $this->error('Unknown module key ['.$module.']. Valid keys: '.implode(', ', array_keys(ModuleCatalog::registered())));

            return self::FAILURE;
        }

        $rawActive = $this->option('active');

        // filter_var(..., FILTER_NULL_ON_FAILURE) alone does not catch a missing
        // or empty value: PHP maps both null and '' to `false`, not to a parse
        // failure, so a bare --active or --active= would otherwise silently
        // deactivate the module. Reject them explicitly before even consulting
        // filter_var, which only needs to catch genuinely malformed strings
        // (e.g. a typo like --active=ture).
        if ($rawActive === null || $rawActive === '') {
            $this->error('Missing value for --active. Use --active=1 or --active=0.');

            return self::FAILURE;
        }

        $active = filter_var($rawActive, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);

        if ($active === null) {
            $this->error("Invalid --active value [{$rawActive}]. Use --active=1 or --active=0.");

            return self::FAILURE;
        }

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

        $this->info("Module [{$module}] is now ".($active ? 'ACTIVE' : 'INACTIVE').'.');

        $this->call('master:report-status');

        return self::SUCCESS;
    }
}
