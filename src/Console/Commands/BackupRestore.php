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
            $base = realpath($path);

            // realpath() di kedua sisi (bukan hanya candidate) supaya symlink/
            // relative segment di $path sendiri tidak bikin prefix check salah.
            $candidate = $base === false ? false : realpath($base.'/'.$this->argument('file'));

            if ($base === false || $candidate === false || ! str_starts_with($candidate, rtrim($base, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR)) {
                $this->error('Invalid backup file: must exist inside the configured backup directory.');

                return self::FAILURE;
            }

            $connection = config('database.connections.tenant', []);

            // Dijalankan lewat shell (bukan Process array murni seperti
            // BackupDatabase) karena di sinilah file gzip perlu benar-benar
            // di-pipe sebagai stdin ke client mysql — ProcessRunnerContract
            // tidak mengekspos parameter input terpisah.
            $shell = sprintf(
                'gunzip -c %s | %s --host %s --user %s %s',
                escapeshellarg($candidate),
                escapeshellarg(config('master.backup.mysql_path')),
                escapeshellarg($connection['host'] ?? '127.0.0.1'),
                escapeshellarg($connection['username'] ?? 'root'),
                escapeshellarg($connection['database'] ?? '')
            );

            // Password via MYSQL_PWD env var, never a CLI argument — a CLI arg is
            // visible to any other process on the host via `ps`.
            $result = $runner->run(['bash', '-c', $shell], ['MYSQL_PWD' => $connection['password'] ?? '']);

            if (! $result->successful()) {
                $this->error('Database restore failed; mysql exited with a non-zero status.');

                return self::FAILURE;
            }

            $this->info('Database restored from '.$candidate);

            return self::SUCCESS;
        } catch (\Throwable $e) {
            Log::warning('Database restore failed.', ['error' => $e->getMessage()]);
            $this->error('Database restore failed; see logs.');

            return self::FAILURE;
        }
    }
}
