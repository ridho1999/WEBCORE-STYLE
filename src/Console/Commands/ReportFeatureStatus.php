<?php

namespace CoreBank\Master\Console\Commands;

use CoreBank\Master\Core\BankConfig;
use CoreBank\Master\Support\Patch\InstalledMasterVersion;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class ReportFeatureStatus extends Command
{
    protected $signature = 'master:report-status';

    protected $description = 'Report this bank\'s active MASTER modules to the Portal';

    public function handle(): int
    {
        $baseUrl = config('services.portal.base_url');
        $token = config('services.portal.token');

        if (empty($baseUrl) || empty($token)) {
            Log::warning('Skipping feature status report: Portal integration is not configured.');
            $this->warn('Portal integration is not configured; skipping status report. See logs.');

            return self::SUCCESS;
        }

        // Sengaja menangkap SEMUA Throwable, bukan hanya error HTTP: command ini
        // berjalan di Scheduler bersama task terjadwal lain milik bank, jadi
        // exception apa pun di sini (jaringan, Portal mati, token salah, atau
        // BankConfig/Composer yang gagal) tidak boleh menjatuhkan task lain.
        try {
            $features = DB::table('tenant_feature_flags')
                ->pluck('active', 'module_key')
                ->map(fn ($active) => (bool) $active)
                ->all();

            $response = Http::withToken($token)
                ->timeout(10)
                ->post(
                    rtrim($baseUrl, '/').'/api/banks/'.app(BankConfig::class)->code().'/feature-status',
                    [
                        // Minor finding: read the same tracked version file
                        // master:patch-apply writes to (falling back to
                        // Composer only when it's absent), same precedence as
                        // InstalledMasterVersion::current()'s own callers —
                        // otherwise this report would keep claiming the
                        // pre-patch version forever after any patch-apply.
                        'master_version' => InstalledMasterVersion::current(),
                        'features' => $features,
                    ],
                );

            if ($response->failed()) {
                Log::warning('Failed to report feature status to Portal.', ['status' => $response->status()]);
                $this->warn('Could not reach Portal; see logs.');
            } else {
                $this->info('Status reported to Portal.');
            }
        } catch (\Throwable $e) {
            Log::warning('Failed to report feature status to Portal.', ['error' => $e->getMessage()]);
            $this->warn('Could not reach Portal; see logs.');
        }

        return self::SUCCESS;
    }
}
