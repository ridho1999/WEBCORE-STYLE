<?php

namespace CoreBank\Master\Console\Commands;

use CoreBank\Master\Core\BankConfig;
use CoreBank\Master\Support\Backup\ProcessRunnerContract;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class BackupDatabase extends Command
{
    protected $signature = 'master:backup-database';

    protected $description = 'Dump the tenant database to a gzipped file, with a retention sweep';

    public function handle(ProcessRunnerContract $runner): int
    {
        // Sengaja menangkap SEMUA Throwable, sama seperti ReportFeatureStatus:
        // command ini jalan di Scheduler bersama task terjadwal lain milik bank,
        // jadi exception apa pun di sini (mis. binary mysqldump tidak ada di
        // PATH, yang melempar ProcessStartFailedException sebelum kita pernah
        // sempat punya ProcessRunResult untuk diperiksa) tidak boleh
        // menjatuhkan task lain atau crash mentah-mentah di Scheduler.
        try {
            $path = config('master.backup.path');

            if (! is_dir($path)) {
                mkdir($path, 0755, true);
            }

            $connection = config('database.connections.tenant', []);

            $command = [
                config('master.backup.mysqldump_path'),
                '--host', $connection['host'] ?? '127.0.0.1',
                '--user', $connection['username'] ?? 'root',
                $connection['database'] ?? '',
            ];

            // Password via MYSQL_PWD env var, never a CLI argument — a CLI arg is
            // visible to any other process on the host via `ps`.
            $result = $runner->run($command, ['MYSQL_PWD' => $connection['password'] ?? '']);

            if (! $result->successful()) {
                $this->error('mysqldump failed; no backup file was written.');

                return self::FAILURE;
            }

            $file = $path.'/'.app(BankConfig::class)->code().'-'.now()->format('Y_m_d_His').'.sql.gz';

            file_put_contents($file, gzencode($result->output));

            // Check the raw dump content (not just the gzipped file's byte count —
            // gzencode('') is itself a few non-zero bytes of gzip header) so a
            // process that exited 0 but was killed mid-write, or ran against wrong
            // credentials and produced nothing, is still caught as a failure.
            if ($result->output === '' || filesize($file) === 0) {
                @unlink($file);
                $this->error('mysqldump produced an empty dump; no backup file was kept.');

                return self::FAILURE;
            }

            $this->sweepRetention($path, $file);

            $this->info('Database backup written to '.$file);

            return self::SUCCESS;
        } catch (\Throwable $e) {
            Log::warning('Database backup failed.', ['error' => $e->getMessage()]);
            $this->error('Database backup failed; see logs.');

            return self::FAILURE;
        }
    }

    private function sweepRetention(string $path, string $justWritten): void
    {
        // Never trust a configured retention_days of 0 or less — that would
        // delete every backup, including the one just written above.
        $retentionDays = max(1, (int) config('master.backup.retention_days'));
        $cutoff = now()->subDays($retentionDays)->timestamp;

        foreach (glob($path.'/*.sql.gz') ?: [] as $file) {
            if ($file !== $justWritten && filemtime($file) < $cutoff) {
                unlink($file);
            }
        }
    }
}
