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

            // umask 0077 masks out every group/other bit for whatever this block
            // creates — 0700 requested for the directory survives untouched (it
            // has no group/other bits to begin with), while file_put_contents()'s
            // default 0666 request below becomes 0600 from the moment the file
            // exists. A separate chmod() after the fact would leave a brief
            // window where the file sits at the host's default umask.
            $previousUmask = umask(0077);

            try {
                if (! is_dir($path)) {
                    mkdir($path, 0700, true);
                }
            } finally {
                umask($previousUmask);
            }

            $lockPath = rtrim($path, DIRECTORY_SEPARATOR).'/.lock';
            $lock = @fopen($lockPath, 'c');

            if ($lock === false || ! flock($lock, LOCK_EX | LOCK_NB)) {
                Log::error('Database backup skipped: another backup/restore operation is already in progress.');
                $this->error('Another backup/restore operation is already in progress.');

                return self::FAILURE;
            }

            try {
                $connection = config('database.connections.tenant');

                // Fail loudly instead of silently falling back to root@127.0.0.1
                // with an empty database name — that would "succeed" against the
                // wrong (or no) database.
                if ($connection === null || empty($connection['database'])) {
                    Log::error('Database backup failed: the tenant database connection is not configured.');
                    $this->error('Database backup failed: the tenant database connection is not configured.');

                    return self::FAILURE;
                }

                $command = $this->mysqldumpCommand($connection);

                // Password via MYSQL_PWD env var, never a CLI argument — a CLI arg is
                // visible to any other process on the host via `ps`.
                $result = $runner->run($command, ['MYSQL_PWD' => $connection['password'] ?? '']);

                if (! $result->successful()) {
                    Log::error('Database backup failed: mysqldump exited with a non-zero status.', [
                        'exit_code' => $result->exitCode,
                        'error_output' => $result->errorOutput,
                    ]);
                    $this->error('mysqldump failed; no backup file was written.');

                    return self::FAILURE;
                }

                $file = $path.'/'.app(BankConfig::class)->code().'-'.now()->format('Y_m_d_His').'.sql.gz';

                $previousUmask = umask(0077);

                try {
                    file_put_contents($file, gzencode($result->output));
                } finally {
                    umask($previousUmask);
                }

                // Check the raw dump content (not just the gzipped file's byte count —
                // gzencode('') is itself a few non-zero bytes of gzip header) so a
                // process that exited 0 but was killed mid-write, or ran against wrong
                // credentials and produced nothing, is still caught as a failure.
                if ($result->output === '' || filesize($file) === 0) {
                    @unlink($file);
                    Log::error('Database backup failed: mysqldump produced an empty dump; no backup file was kept.');
                    $this->error('mysqldump produced an empty dump; no backup file was kept.');

                    return self::FAILURE;
                }

                $this->sweepRetention($path, $file);

                $this->info('Database backup written to '.$file);

                return self::SUCCESS;
            } finally {
                flock($lock, LOCK_UN);
                fclose($lock);
            }
        } catch (\Throwable $e) {
            Log::error('Database backup failed.', ['error' => $e->getMessage()]);
            $this->error('Database backup failed; see logs.');

            return self::FAILURE;
        }
    }

    /**
     * Build the mysqldump argv, branching on whichever connection method the
     * tenant connection actually configures: a unix socket, or a host (with
     * an optional port) — the two are mutually exclusive, standard MySQL CLI
     * connection methods, so we never send both.
     */
    private function mysqldumpCommand(array $connection): array
    {
        $command = [config('master.backup.mysqldump_path')];

        if (! empty($connection['unix_socket'])) {
            $command[] = '--socket';
            $command[] = $connection['unix_socket'];
        } else {
            $command[] = '--host';
            $command[] = $connection['host'] ?? '127.0.0.1';

            if (! empty($connection['port'])) {
                $command[] = '--port';
                $command[] = (string) $connection['port'];
            }
        }

        $command[] = '--user';
        $command[] = $connection['username'] ?? 'root';

        // Consistent non-locking snapshot: without --single-transaction, mysqldump
        // takes table locks on non-InnoDB-aware dumps, which is unacceptable
        // against the architecture spec's millions-of-rows tenant tables.
        // --quick streams rows instead of buffering the whole result set in memory.
        $command[] = '--single-transaction';
        $command[] = '--quick';

        $command[] = $connection['database'];

        return $command;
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
