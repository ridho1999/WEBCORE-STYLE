<?php

namespace CoreBank\Master\Console\Commands;

use CoreBank\Master\Core\BankConfig;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Bank-side pull counterpart of ReportFeatureStatus's push. Portal never
 * opens a connection into a bank's tenant database (the topology is
 * bank -> Portal only, see ReportFeatureStatus's own doc comment), so
 * applying a feature toggle made on Portal has to be the bank asking
 * "what do you want active?" rather than Portal telling it directly.
 *
 * Deliberately does NOT call master:patch-apply: a feature toggle and a
 * code deployment are different operations, and chaining them here would
 * make patch:apply implicit and unreviewable. Applying code updates stays
 * a deliberate, separate step.
 */
class SyncFeatures extends Command
{
    protected $signature = 'master:sync-features';

    protected $description = "Pull this bank's desired feature state from the Portal and apply any changes locally";

    public function handle(): int
    {
        $baseUrl = config('services.portal.base_url');
        $token = config('services.portal.token');

        if (empty($baseUrl) || empty($token)) {
            Log::warning('Skipping feature sync: Portal integration is not configured.');
            $this->warn('Portal integration is not configured; skipping feature sync. See logs.');

            return self::SUCCESS;
        }

        // Sengaja menangkap SEMUA Throwable, sama seperti ReportFeatureStatus:
        // command ini berjalan di Scheduler bersama task terjadwal lain milik
        // bank, jadi exception apa pun di sini tidak boleh menjatuhkan task lain.
        try {
            $response = Http::withToken($token)
                ->timeout(10)
                ->get(rtrim($baseUrl, '/').'/api/banks/'.app(BankConfig::class)->code().'/desired-features');

            if ($response->failed()) {
                Log::warning('Failed to fetch desired features from Portal.', ['status' => $response->status()]);
                $this->warn('Could not reach Portal; see logs.');

                return self::SUCCESS;
            }

            $changed = false;

            foreach ((array) $response->json('desired_features', []) as $moduleKey => $active) {
                if ($this->applyIfChanged((string) $moduleKey, (bool) $active)) {
                    $changed = true;
                }
            }

            // Only report back when something actually moved: an unconditional
            // report here would duplicate the scheduler's own */15 report-status
            // run for every sync that found nothing to change.
            if ($changed) {
                $this->call('master:report-status');
            }

            $this->info('Feature sync complete.');
        } catch (Throwable $e) {
            Log::warning('Failed to sync features from Portal.', ['error' => $e->getMessage()]);
            $this->warn('Could not reach Portal; see logs.');
        }

        return self::SUCCESS;
    }

    /**
     * Same check-then-write semantics as SetFeatureFlag: activated_at is
     * only (re)written when the module moves from inactive to active, and
     * left untouched on deactivation or when nothing changes.
     */
    private function applyIfChanged(string $moduleKey, bool $active): bool
    {
        $existing = DB::table('tenant_feature_flags')->where('module_key', $moduleKey)->first();

        if ($existing && (bool) $existing->active === $active) {
            return false;
        }

        $now = now();

        if ($existing) {
            $changes = ['active' => $active, 'updated_at' => $now];

            if ($active && ! (bool) $existing->active) {
                $changes['activated_at'] = $now;
            }

            DB::table('tenant_feature_flags')->where('module_key', $moduleKey)->update($changes);
        } else {
            DB::table('tenant_feature_flags')->insert([
                'module_key' => $moduleKey,
                'active' => $active,
                'activated_at' => $active ? $now : null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        return true;
    }
}
