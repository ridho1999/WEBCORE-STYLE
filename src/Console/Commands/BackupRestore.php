<?php

namespace CoreBank\Master\Console\Commands;

use CoreBank\Master\Console\Concerns\WritesUntrustedOutput;
use CoreBank\Master\Support\Backup\DatabaseRestoreService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

class BackupRestore extends Command
{
    use WritesUntrustedOutput;

    protected $signature = 'master:backup-restore {file}';

    protected $description = 'Restore the tenant database from a gzipped backup file in the configured backup directory';

    public function handle(DatabaseRestoreService $service): int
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
                $result = $service->restore($this->argument('file'));

                $this->safeOutput('info', 'Database restored from '.$this->argument('file'));

                foreach ($result->unrestored as $notice) {
                    $this->safeOutput('warn', 'Note: '.$notice);
                }

                if ($result->recreatedRoutines !== []) {
                    $this->safeOutput('warn', 'Note: '.$result->describeLostGrants());
                }

                return self::SUCCESS;
            } catch (Throwable $e) {
                Log::error('Database restore failed: '.$e->getMessage(), ['file' => $this->argument('file')]);
                $this->safeOutput('error', 'Database restore failed: '.$e->getMessage());

                return self::FAILURE;
            } finally {
                flock($lock, LOCK_UN);
                fclose($lock);
            }
        } catch (Throwable $e) {
            Log::error('Database restore failed.', ['error' => $e->getMessage()]);
            $this->error('Database restore failed; see logs.');

            return self::FAILURE;
        }
    }
}
