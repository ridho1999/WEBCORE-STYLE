<?php

namespace CoreBank\Master\Console\Commands;

use CoreBank\Master\Support\Backup\ProcessRunnerContract;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class BackupRestore extends Command
{
    protected $signature = 'master:backup-restore {file}';

    protected $description = 'Restore the tenant database from a gzipped backup file in the configured backup directory';

    public function handle(ProcessRunnerContract $runner): int
    {
        // Sama seperti BackupDatabase: tangkap semua Throwable supaya command
        // destruktif ini tidak pernah crash mentah-mentah di tangan operator.
        try {
            $path = config('master.backup.path');

            $lockPath = rtrim($path, DIRECTORY_SEPARATOR).'/.lock';
            $lock = @fopen($lockPath, 'c');

            if ($lock === false || ! flock($lock, LOCK_EX | LOCK_NB)) {
                Log::error('Database restore skipped: another backup/restore operation is already in progress.');
                $this->error('Another backup/restore operation is already in progress.');

                return self::FAILURE;
            }

            try {
                $base = realpath($path);

                // realpath() di kedua sisi (bukan hanya candidate) supaya symlink/
                // relative segment di $path sendiri tidak bikin prefix check salah.
                $candidate = $base === false ? false : realpath($base.'/'.$this->argument('file'));

                if ($base === false || $candidate === false || ! str_starts_with($candidate, rtrim($base, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR)) {
                    Log::error('Database restore failed: invalid backup file argument.', ['file' => $this->argument('file')]);
                    $this->error('Invalid backup file: must exist inside the configured backup directory.');

                    return self::FAILURE;
                }

                $connection = config('database.connections.tenant');

                // Fail loudly instead of silently falling back to root@127.0.0.1
                // with an empty database name — that would restore into the
                // wrong (or no) database without a word of warning.
                if ($connection === null || empty($connection['database'])) {
                    Log::error('Database restore failed: the tenant database connection is not configured.');
                    $this->error('Database restore failed: the tenant database connection is not configured.');

                    return self::FAILURE;
                }

                // Validate the gzip stream's integrity BEFORE touching the database
                // at all. This catches a truncated/corrupt backup file up front —
                // relying on the restore pipe's own exit status alone (below) would
                // only catch it *after* mysql had already applied a partial dump.
                $integrity = $runner->run(['gunzip', '-t', $candidate]);

                if (! $integrity->successful()) {
                    Log::error('Database restore failed: backup file failed gzip integrity check.', [
                        'file' => $candidate,
                        'exit_code' => $integrity->exitCode,
                        'error_output' => $integrity->errorOutput,
                    ]);
                    $this->error('Database restore failed: backup file is corrupt or truncated.');

                    return self::FAILURE;
                }

                // Dijalankan lewat shell (bukan Process array murni seperti
                // BackupDatabase) karena di sinilah file gzip perlu benar-benar
                // di-pipe sebagai stdin ke client mysql — ProcessRunnerContract
                // tidak mengekspos parameter input terpisah.
                //
                // `set -o pipefail` memastikan status exit shell ini adalah status
                // exit PERTAMA yang gagal di pipeline (gunzip ATAU mysql), bukan
                // cuma status exit mysql seperti bash default — tanpa ini, stream
                // gzip yang terpotong tetap bisa membuat mysql exit 0 setelah cuma
                // menerapkan sebagian dump.
                $shell = sprintf(
                    'set -o pipefail; gunzip -c %s | %s',
                    escapeshellarg($candidate),
                    implode(' ', array_map('escapeshellarg', $this->mysqlCommand($connection)))
                );

                // Password via MYSQL_PWD env var, never a CLI argument — a CLI arg is
                // visible to any other process on the host via `ps`.
                $result = $runner->run(['bash', '-c', $shell], ['MYSQL_PWD' => $connection['password'] ?? '']);

                if (! $result->successful()) {
                    Log::error('Database restore failed: restore pipe exited with a non-zero status.', [
                        'exit_code' => $result->exitCode,
                        'error_output' => $result->errorOutput,
                    ]);
                    $this->error('Database restore failed; mysql exited with a non-zero status.');

                    return self::FAILURE;
                }

                $this->info('Database restored from '.$candidate);

                return self::SUCCESS;
            } finally {
                flock($lock, LOCK_UN);
                fclose($lock);
            }
        } catch (\Throwable $e) {
            Log::error('Database restore failed.', ['error' => $e->getMessage()]);
            $this->error('Database restore failed; see logs.');

            return self::FAILURE;
        }
    }

    /**
     * Build the mysql client argv, branching on whichever connection method the
     * tenant connection actually configures: a unix socket, or a host (with an
     * optional port) — the two are mutually exclusive, standard MySQL CLI
     * connection methods, so we never send both. Every element still passes
     * through escapeshellarg() at the call site before it's joined into the
     * shell string above.
     */
    private function mysqlCommand(array $connection): array
    {
        $command = [config('master.backup.mysql_path')];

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
        $command[] = $connection['database'];

        return $command;
    }
}
