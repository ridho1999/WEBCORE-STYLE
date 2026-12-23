<?php

namespace CoreBank\Master\Console\Commands;

use CoreBank\Master\Support\Backup\DatabaseBackupService;
use CoreBank\Master\Support\Backup\DatabaseRestoreService;
use CoreBank\Master\Support\Backup\ProcessRunnerContract;
use CoreBank\Master\Support\Patch\PatchInspector;
use CoreBank\Master\Support\Patch\PatchManifest;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;
use ZipArchive;

/**
 * Apply patches during low-traffic windows. Writes made to the tenant
 * database between the pre-apply backup and a later rollback-restore (if one
 * turns out to be needed) are NOT preserved by that restore — a standard,
 * accepted trade-off of any backup/restore-based rollback strategy, not
 * unique to this command. There is no maintenance-mode mechanism here.
 */
class PatchApply extends Command
{
    protected $signature = 'master:patch-apply {path}';

    protected $description = 'Apply a patch zip: validate, back up DB and files, write the payload, run new migrations, and roll both back on failure';

    public function handle(
        PatchInspector $inspector,
        ProcessRunnerContract $runner,
        DatabaseBackupService $backupService,
        DatabaseRestoreService $restoreService
    ): int {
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

        foreach ($report->driftWarnings as $warning) {
            $this->warn($warning);
        }

        // I3(a): reject path traversal / escape from install_path, for both
        // files/ and migrations/ entries, before anything else is touched.
        try {
            $this->validatePayloadPaths($manifest);
        } catch (Throwable $e) {
            $this->error('Patch rejected: '.$e->getMessage());

            return self::FAILURE;
        }

        // I2: migrate must act on the exact same database backup/restore just
        // acted on — never silently touch two different databases because
        // config('database.default') happens to differ from the tenant
        // connection backup/restore use.
        try {
            $migrateDatabaseOption = $this->resolveMigrateDatabaseOption();
        } catch (Throwable $e) {
            $this->error('Patch rejected: '.$e->getMessage());

            return self::FAILURE;
        }

        $installPath = rtrim(config('master.patch.install_path'), DIRECTORY_SEPARATOR);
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

        // C2 ruling: the lock is acquired exactly once, here, and held
        // CONTINUOUSLY through backup, write, migrate, and rollback (if
        // needed) — released only in this one top-level finally. Backup and
        // restore are invoked as plain service objects resolved from the
        // container, never through Artisan::call('master:backup-...'), so
        // nothing in this call stack ever attempts to flock() this same file
        // a second time.
        try {
            try {
                $backupFullPath = $backupService->backup();
            } catch (Throwable $e) {
                Log::error('Patch apply aborted: database backup failed; no files were touched.', ['error' => $e->getMessage()]);
                $this->error('Patch apply aborted: database backup failed: '.$e->getMessage());

                return self::FAILURE;
            }

            $backupFile = basename($backupFullPath);
            $snapshotPath = $backupPath.'/patch-file-snapshot-'.now()->format('Y_m_d_His').'.tar.gz';

            try {
                [$toSnapshot, $toDeleteOnRollback] = $this->classifyTargets($manifest, $installPath);
                $snapshotted = $this->snapshotFiles($toSnapshot, $installPath, $snapshotPath, $runner);
            } catch (Throwable $e) {
                // Nothing has been written yet at this point — the database
                // backup above is simply an unused, harmless extra file.
                Log::error('Patch apply aborted: could not snapshot installed files; no files were touched.', ['error' => $e->getMessage()]);
                $this->error('Patch apply aborted: '.$e->getMessage());

                return self::FAILURE;
            }

            try {
                $this->writePayload($path, $manifest, $installPath);

                if ($manifest->newMigrations !== []) {
                    // In production $installPath IS the package root MasterServiceProvider
                    // already registered via loadMigrationsFrom(), so this is a harmless
                    // duplicate of an already-known path; it's what actually makes a
                    // freshly-written migration file discoverable at all when install_path
                    // has been overridden away from the package's own source directory
                    // (as every test here does).
                    $this->laravel['migrator']->path($installPath.'/database/migrations');
                }

                $migrateOptions = array_filter(['--force' => true, '--database' => $migrateDatabaseOption]);

                // Laravel's `migrate` command does not always convert a
                // migration's own thrown exception into a plain non-zero exit
                // code — depending on the failure, it can also propagate
                // straight out of Artisan::call() as an uncaught Throwable.
                // Both are handled the same way: name which specific
                // migration most likely failed rather than surfacing either
                // a bare "non-zero status" or the migration's own raw message
                // with no context.
                try {
                    $migrateExit = Artisan::call('migrate', $migrateOptions);

                    if ($migrateExit !== self::SUCCESS) {
                        throw new RuntimeException('migrate exited with a non-zero status');
                    }
                } catch (Throwable $e) {
                    throw new RuntimeException($this->describeMigrationFailure($manifest, $migrateDatabaseOption, $e));
                }

                $this->recordInstalledVersion($manifest->toVersion);

                Log::info('Patch applied successfully.', ['to_version' => $manifest->toVersion]);
                $this->info("Patch applied successfully. New version: {$manifest->toVersion}");

                return self::SUCCESS;
            } catch (Throwable $e) {
                return $this->rollback(
                    $e,
                    $restoreService,
                    $runner,
                    $backupFile,
                    $backupPath,
                    $snapshotPath,
                    $snapshotted,
                    $toDeleteOnRollback,
                    $installPath,
                );
            }
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    /**
     * C1: a failed rollback must never be reported as a success. Both the
     * database restore and the file-snapshot restore are checked explicitly
     * (and independently of each other); anything newly created by the
     * failed apply attempt is also deleted so a true rollback leaves nothing
     * behind that wasn't there before (C3). The message distinguishes a
     * clean rollback from one that needs manual recovery, naming exactly
     * which artifacts an operator would need for that recovery.
     */
    private function rollback(
        Throwable $cause,
        DatabaseRestoreService $restoreService,
        ProcessRunnerContract $runner,
        string $backupFile,
        string $backupPath,
        string $snapshotPath,
        bool $snapshotted,
        array $toDeleteOnRollback,
        string $installPath
    ): int {
        $this->error('Patch apply failed: '.$cause->getMessage().'. Rolling back.');
        Log::error('Patch apply failed; rolling back.', ['error' => $cause->getMessage()]);

        $dbRestoreError = null;

        try {
            $restoreService->restore($backupFile);
        } catch (Throwable $e) {
            $dbRestoreError = $e->getMessage();
        }

        $fileRestoreError = null;

        if ($snapshotted) {
            try {
                $this->restoreFiles($snapshotPath, $installPath, $runner);
            } catch (Throwable $e) {
                $fileRestoreError = $e->getMessage();
            }
        }

        $cleanupError = null;

        try {
            $this->deleteNewlyCreatedPaths($toDeleteOnRollback, $installPath);
        } catch (Throwable $e) {
            $cleanupError = $e->getMessage();
        }

        if ($dbRestoreError === null && $fileRestoreError === null && $cleanupError === null) {
            $this->error('Rollback succeeded: database and files restored to their pre-apply state.');

            return self::FAILURE;
        }

        Log::error('Patch apply rollback incomplete; manual recovery needed.', [
            'db_restore_error' => $dbRestoreError,
            'file_restore_error' => $fileRestoreError,
            'cleanup_error' => $cleanupError,
            'backup_file' => $backupFile,
            'snapshot_path' => $snapshotPath,
        ]);

        $this->error('ROLLBACK INCOMPLETE — manual recovery needed.');
        $this->error("Database dump for manual restore: {$backupFile} (in {$backupPath})");
        $this->error("File snapshot for manual restore: {$snapshotPath}");

        if ($dbRestoreError !== null) {
            $this->error('Database restore failed: '.$dbRestoreError);
        }

        if ($fileRestoreError !== null) {
            $this->error('File restore failed: '.$fileRestoreError);
        }

        if ($cleanupError !== null) {
            $this->error('Cleanup of newly-created files failed: '.$cleanupError);
        }

        return self::FAILURE;
    }

    /**
     * I2: decide which connection `migrate` should be told to use (via
     * `--database`), so it never silently operates on a different database
     * than the one backup/restore just acted on.
     *
     * - If the default connection and the tenant connection both specify a
     *   host+database and those AGREE, there's nothing to redirect — `null`
     *   (migrate keeps using the default connection, as it always has).
     * - If both specify a host+database and they DISAGREE, that is exactly
     *   the silent-two-databases risk this check exists for: fail loudly.
     * - If they aren't comparable this way (e.g. a non-networked default
     *   driver), explicitly target the tenant connection — but only when the
     *   tenant connection is itself a usable Artisan/Laravel connection (has
     *   a `driver` configured); otherwise there is nothing else to target,
     *   so fall back to the default connection.
     */
    private function resolveMigrateDatabaseOption(): ?string
    {
        $tenant = config('database.connections.tenant') ?? [];
        $defaultName = config('database.default');
        $default = config("database.connections.{$defaultName}") ?? [];

        $bothNetworked = isset($default['host'], $tenant['host'], $default['database'], $tenant['database']);

        if ($bothNetworked && $default['host'] === $tenant['host'] && $default['database'] === $tenant['database']) {
            return null;
        }

        if ($bothNetworked) {
            throw new RuntimeException(
                "the default database connection ('{$defaultName}') and the tenant connection point at different databases"
                .' — migrations must run against the same database backup/restore act on'
            );
        }

        return isset($tenant['driver']) ? 'tenant' : null;
    }

    /**
     * I3(a): reject any payload path (files/ or migrations/) containing a
     * `.`/`..` segment, an absolute path, or a null byte — independent of
     * whatever PatchInspector/PatchBuildService may already filter, since
     * this is the one piece of code that actually writes outside the zip.
     */
    private function validatePayloadPaths(PatchManifest $manifest): void
    {
        foreach ([...$manifest->changedFiles, ...$manifest->addedFiles, ...$manifest->removedFiles] as $entry) {
            $this->assertPathSafe($entry['path']);
        }

        foreach ($manifest->newMigrations as $filename) {
            $this->assertPathSafe($filename);
        }
    }

    private function assertPathSafe(string $relative): void
    {
        if ($relative === '' || str_starts_with($relative, '/') || str_contains($relative, "\0")) {
            throw new RuntimeException("unsafe path in patch manifest: {$relative}");
        }

        foreach (explode('/', $relative) as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                throw new RuntimeException("unsafe path in patch manifest: {$relative}");
            }
        }
    }

    /**
     * C3: every distinct path this patch could touch — changed, added, and
     * removed files, plus the destination of every new migration — is
     * classified by whether it exists BEFORE any write happens. One that
     * exists is snapshotted (so a rollback can restore its exact prior
     * content); one that doesn't is tracked for deletion on rollback (a true
     * rollback leaves nothing behind that wasn't there before — an
     * `addedFiles`/migration target that unexpectedly already existed is
     * therefore snapshotted and restored, never silently overwritten with no
     * way back).
     *
     * @return array{0: list<string>, 1: list<string>} [$toSnapshot, $toDeleteOnRollback]
     */
    private function classifyTargets(PatchManifest $manifest, string $installPath): array
    {
        $targets = [];

        foreach ([...$manifest->changedFiles, ...$manifest->addedFiles, ...$manifest->removedFiles] as $entry) {
            $targets[$entry['path']] = true;
        }

        foreach ($manifest->newMigrations as $filename) {
            $targets['database/migrations/'.$filename] = true;
        }

        $toSnapshot = [];
        $toDeleteOnRollback = [];

        foreach (array_keys($targets) as $relative) {
            if (is_file($installPath.'/'.$relative)) {
                $toSnapshot[] = $relative;
            } else {
                $toDeleteOnRollback[] = $relative;
            }
        }

        return [$toSnapshot, $toDeleteOnRollback];
    }

    /**
     * Snapshots every given path's CURRENT on-disk content into a tar.gz
     * before any write happens, so a failure partway through can restore
     * exact prior byte content. Returns false (writes nothing) when the list
     * is empty — there is nothing to snapshot or later restore.
     */
    private function snapshotFiles(array $relativePaths, string $installPath, string $snapshotPath, ProcessRunnerContract $runner): bool
    {
        if ($relativePaths === []) {
            return false;
        }

        $result = $runner->run(['tar', '-czf', $snapshotPath, '-C', $installPath, ...$relativePaths]);

        if (! $result->successful()) {
            throw new RuntimeException('failed to snapshot installed files before applying the patch: '.$result->errorOutput);
        }

        return true;
    }

    private function restoreFiles(string $snapshotPath, string $installPath, ProcessRunnerContract $runner): void
    {
        $result = $runner->run(['tar', '-xzf', $snapshotPath, '-C', $installPath]);

        if (! $result->successful()) {
            throw new RuntimeException('tar extraction failed while restoring the file snapshot: '.$result->errorOutput);
        }
    }

    /**
     * C3: deletes every path that did NOT exist before this patch attempt —
     * newly-added files and newly-copied migration files alike — so a
     * rollback leaves nothing behind that wasn't there before. A path that
     * was never actually written (the failure happened before reaching it)
     * is simply not present, and is silently skipped.
     */
    private function deleteNewlyCreatedPaths(array $relativePaths, string $installPath): void
    {
        foreach ($relativePaths as $relative) {
            $full = $installPath.'/'.$relative;

            if (is_file($full)) {
                unlink($full);
            }
        }
    }

    private function writePayload(string $zipPath, PatchManifest $manifest, string $installPath): void
    {
        $zip = new ZipArchive();

        if ($zip->open($zipPath) !== true) {
            throw new RuntimeException("unable to re-open patch zip: {$zipPath}");
        }

        try {
            foreach ([...$manifest->changedFiles, ...$manifest->addedFiles] as $entry) {
                $relative = $entry['path'];
                $contents = $zip->getFromName('files/'.$relative);

                if ($contents === false) {
                    throw new RuntimeException("patch zip is missing payload for file: {$relative}");
                }

                $destination = $installPath.'/'.$relative;
                $this->ensureDirectoryExists(dirname($destination));
                file_put_contents($destination, $contents);

                // I3(c): verify what actually landed on disk against the
                // manifest's own expectation — a mismatch (corrupt zip entry,
                // filesystem fault, etc.) is treated as a write failure and
                // triggers the same rollback as any other apply failure.
                $expected = $entry['to_sha256'] ?? null;

                if ($expected !== null && hash_file('sha256', $destination) !== $expected) {
                    throw new RuntimeException("checksum mismatch after writing file: {$relative}");
                }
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
                    throw new RuntimeException("patch zip is missing migration payload: {$filename}");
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

    /**
     * I1: a successful apply records the manifest's to_version as the plain
     * string contents of config('master.patch.version_file') —
     * InstalledMasterVersion::current() reads this file first, before ever
     * consulting Composer's install metadata.
     */
    private function recordInstalledVersion(string $toVersion): void
    {
        $versionFile = config('master.patch.version_file');
        $this->ensureDirectoryExists(dirname($versionFile));
        file_put_contents($versionFile, $toVersion);
    }

    /**
     * Best-effort diagnostic naming which specific migration likely failed,
     * rather than just the raw "migrate exited non-zero" text or an
     * uncaught migration exception's own message with no context: every
     * manifest migration's basename is checked against the `migrations`
     * table on whichever connection migrate was just told to use, in order —
     * the first one NOT recorded is reported. Never throws: if the
     * connection can't be queried for any reason, falls back to $cause's own
     * message rather than letting a diagnostic-only lookup itself crash the
     * rollback path.
     */
    private function describeMigrationFailure(PatchManifest $manifest, ?string $databaseOption, Throwable $cause): string
    {
        if ($manifest->newMigrations === []) {
            return $cause->getMessage();
        }

        try {
            $connection = DB::connection($databaseOption ?? config('database.default'));
            $names = array_map(fn ($filename) => pathinfo($filename, PATHINFO_FILENAME), $manifest->newMigrations);
            $applied = $connection->table('migrations')->whereIn('migration', $names)->pluck('migration')->all();

            foreach ($manifest->newMigrations as $index => $originalFilename) {
                if (! in_array($names[$index], $applied, true)) {
                    return "migration failed to apply: {$originalFilename}";
                }
            }
        } catch (Throwable) {
            // Diagnostic-only — fall through to $cause's own message below.
        }

        return $cause->getMessage();
    }
}
