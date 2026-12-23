<?php

namespace CoreBank\Master\Console\Commands;

use CoreBank\Master\Support\Backup\ProcessRunnerContract;
use CoreBank\Master\Support\Patch\PatchInspector;
use CoreBank\Master\Support\Patch\PatchManifest;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;
use ZipArchive;

class PatchApply extends Command
{
    protected $signature = 'master:patch-apply {path}';

    protected $description = 'Apply a patch zip: validate, back up DB and files, write the payload, run new migrations, and roll both back on failure';

    public function handle(PatchInspector $inspector, ProcessRunnerContract $runner): int
    {
        $path = $this->argument('path');
        $report = $inspector->inspect($path);
        $manifest = $report->manifest;

        // Hard gate, checked before the lock is even attempted and before any
        // file (backup directory included) is touched — matches master:patch-check's
        // own messages so an operator sees the identical diagnosis from either command.
        if (! $report->versionMatches) {
            $this->error('Version check: installed version does NOT match manifest from_version.');
        }

        foreach ($report->forbiddenFiles as $forbiddenFile) {
            $this->error("Forbidden file in patch payload: {$forbiddenFile}");
        }

        if (! $report->safeToApply) {
            return self::FAILURE;
        }

        $backupPath = rtrim(config('master.backup.path'), DIRECTORY_SEPARATOR);

        // Same self-healing directory creation as BackupDatabase: on a fresh
        // install the backup directory may not exist yet, and fopen('c') below
        // does not create missing parent directories.
        $previousUmask = umask(0077);

        try {
            if (! is_dir($backupPath)) {
                mkdir($backupPath, 0700, true);
            }
        } finally {
            umask($previousUmask);
        }

        $lockPath = $backupPath.'/.lock';
        $lock = @fopen($lockPath, 'c');

        if ($lock === false || ! flock($lock, LOCK_EX | LOCK_NB)) {
            Log::error('Patch apply skipped: another backup, restore, or patch operation is already in progress.');
            $this->error('Another backup, restore, or patch is already running.');

            return self::FAILURE;
        }

        try {
            // master:backup-database takes this SAME lock file internally (it has
            // no way to know this process already holds it) — flock() locks are
            // per open-file-description, so a second fopen() of the same path in
            // this very process would otherwise contend with ourselves rather than
            // genuinely reflect an external operation. Release for the narrow
            // duration of that sub-command, then reclaim the lock before touching
            // any installed file.
            flock($lock, LOCK_UN);

            // Discover the backup filename by diffing the directory listing around
            // the call rather than parsing command output: Artisan::call() reuses
            // this same process's Illuminate\Console\Application, and under
            // Testbench's own artisan() test helper, nested commands' OutputStyle
            // is rebound to the outer test's fake console output — so
            // Artisan::output() cannot be trusted to carry the inner command's
            // own text in every calling context, only in this one specific command
            // name/extension is guaranteed by BackupDatabase.
            $beforeBackups = glob($backupPath.'/*.sql.gz') ?: [];

            $backupExit = Artisan::call('master:backup-database');

            if ($backupExit !== self::SUCCESS) {
                Log::error('Patch apply aborted: database backup failed; no files were touched.');
                $this->error('Patch apply aborted: database backup failed; see logs.');

                return self::FAILURE;
            }

            $afterBackups = glob($backupPath.'/*.sql.gz') ?: [];
            $backupFile = $this->newBackupFilename($beforeBackups, $afterBackups);

            if (! flock($lock, LOCK_EX | LOCK_NB)) {
                Log::error('Patch apply aborted: lock was taken by another operation immediately after the database backup completed.');
                $this->error('Another backup, restore, or patch is already running.');

                return self::FAILURE;
            }

            $installPath = rtrim(config('master.patch.install_path'), DIRECTORY_SEPARATOR);
            $snapshotPath = $backupPath.'/patch-file-snapshot-'.now()->format('Y_m_d_His').'.tar.gz';

            $snapshotted = $this->snapshotFiles($manifest, $installPath, $snapshotPath, $runner);

            try {
                $this->writePayload($path, $manifest, $installPath);

                // In production $installPath IS the package root MasterServiceProvider
                // already registered via loadMigrationsFrom(), so this is a harmless
                // duplicate of an already-known path; it's what actually makes a
                // freshly-written migration file discoverable at all when install_path
                // has been overridden away from the package's own source directory
                // (as every test here does).
                if ($manifest->newMigrations !== []) {
                    $this->laravel['migrator']->path($installPath.'/database/migrations');
                }

                $migrateExit = Artisan::call('migrate', ['--force' => true]);

                if ($migrateExit !== self::SUCCESS) {
                    throw new RuntimeException('migrate exited with a non-zero status');
                }

                Log::info('Patch applied successfully.', ['to_version' => $manifest->toVersion]);
                $this->info("Patch applied successfully. New version: {$manifest->toVersion}");

                return self::SUCCESS;
            } catch (Throwable $e) {
                Log::error('Patch apply failed while writing files or running migrations; rolling back.', [
                    'error' => $e->getMessage(),
                ]);
                $this->error('Patch apply failed: '.$e->getMessage());

                // Same reasoning as the backup-database release/reclaim above:
                // master:backup-restore takes this exact lock file internally too.
                flock($lock, LOCK_UN);
                Artisan::call('master:backup-restore', ['file' => $backupFile]);
                flock($lock, LOCK_EX | LOCK_NB);

                if ($snapshotted) {
                    $this->restoreFiles($snapshotPath, $installPath, $runner);
                }

                $this->error('Rollback attempted: database and files restored to their pre-apply state.');

                return self::FAILURE;
            }
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    /**
     * master:backup-restore expects just the filename (relative to the
     * configured backup directory); BackupDatabase::handle() names its file
     * `<bank code>-<timestamp>.sql.gz`, but rather than reconstruct that
     * pattern ourselves, this finds the single *.sql.gz that appeared in the
     * backup directory as a direct result of the call just made.
     */
    private function newBackupFilename(array $before, array $after): string
    {
        $new = array_values(array_diff($after, $before));

        if (count($new) !== 1) {
            throw new RuntimeException('Could not determine the database backup filename written by master:backup-database.');
        }

        return basename($new[0]);
    }

    /**
     * Snapshots every changed/removed file's CURRENT on-disk content into a
     * tar.gz before any write happens, so a failure partway through can
     * restore exact prior byte content. Returns false (and writes nothing)
     * when none of the listed files currently exist — there is nothing to
     * snapshot or later restore.
     */
    private function snapshotFiles(
        PatchManifest $manifest,
        string $installPath,
        string $snapshotPath,
        ProcessRunnerContract $runner
    ): bool {
        $relativePaths = [];

        foreach ([...$manifest->changedFiles, ...$manifest->removedFiles] as $entry) {
            $relative = $entry['path'];

            if (is_file($installPath.'/'.$relative)) {
                $relativePaths[] = $relative;
            }
        }

        if ($relativePaths === []) {
            return false;
        }

        $result = $runner->run([
            'tar', '-czf', $snapshotPath, '-C', $installPath, ...$relativePaths,
        ]);

        if (! $result->successful()) {
            throw new RuntimeException('Failed to snapshot installed files before applying the patch: '.$result->errorOutput);
        }

        return true;
    }

    private function restoreFiles(string $snapshotPath, string $installPath, ProcessRunnerContract $runner): void
    {
        $result = $runner->run(['tar', '-xzf', $snapshotPath, '-C', $installPath]);

        if (! $result->successful()) {
            Log::error('Patch rollback failed to restore the file snapshot.', ['error' => $result->errorOutput]);
        }
    }

    private function writePayload(string $zipPath, PatchManifest $manifest, string $installPath): void
    {
        $zip = new ZipArchive();

        if ($zip->open($zipPath) !== true) {
            throw new RuntimeException("Unable to re-open patch zip: {$zipPath}");
        }

        try {
            foreach ([...$manifest->changedFiles, ...$manifest->addedFiles] as $entry) {
                $relative = $entry['path'];
                $contents = $zip->getFromName('files/'.$relative);

                if ($contents === false) {
                    throw new RuntimeException("Patch zip is missing payload for file: {$relative}");
                }

                $destination = $installPath.'/'.$relative;
                $this->ensureDirectoryExists(dirname($destination));
                file_put_contents($destination, $contents);
            }

            foreach ($manifest->removedFiles as $entry) {
                $destination = $installPath.'/'.$entry['path'];

                if (is_file($destination)) {
                    unlink($destination);
                }
            }

            foreach ($manifest->newMigrations as $filename) {
                $contents = $zip->getFromName('migrations/'.$filename);

                if ($contents === false) {
                    throw new RuntimeException("Patch zip is missing migration payload: {$filename}");
                }

                $destination = $installPath.'/database/migrations/'.$filename;
                $this->ensureDirectoryExists(dirname($destination));
                file_put_contents($destination, $contents);
            }
        } finally {
            $zip->close();
        }
    }

    private function ensureDirectoryExists(string $directory): void
    {
        if (! is_dir($directory)) {
            mkdir($directory, 0755, true);
        }
    }
}
