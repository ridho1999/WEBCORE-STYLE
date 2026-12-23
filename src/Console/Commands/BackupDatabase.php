<?php

namespace CoreBank\Master\Console\Commands;

use CoreBank\Master\Console\Concerns\WritesUntrustedOutput;
use CoreBank\Master\Support\Backup\DatabaseBackupService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

class BackupDatabase extends Command
{
    use WritesUntrustedOutput;

    protected $signature = 'master:backup-database';

    protected $description = 'Dump the tenant database to a gzipped file, with a retention sweep';

    public function handle(DatabaseBackupService $service): int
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
                $file = $service->backup();

                $this->safeOutput('info', 'Database backup written to '.$file);

                return self::SUCCESS;
            } catch (Throwable $e) {
                Log::error('Database backup failed: '.$e->getMessage());
                $this->safeOutput('error', 'Database backup failed: '.$e->getMessage());

                return self::FAILURE;
            } finally {
                flock($lock, LOCK_UN);
                fclose($lock);
            }
        } catch (Throwable $e) {
            Log::error('Database backup failed.', ['error' => $e->getMessage()]);
            $this->error('Database backup failed; see logs.');

            return self::FAILURE;
        }
    }
}
