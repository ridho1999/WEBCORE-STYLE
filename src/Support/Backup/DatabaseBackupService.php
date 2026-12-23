<?php

namespace CoreBank\Master\Support\Backup;

use CoreBank\Master\Core\BankConfig;
use RuntimeException;

/**
 * Pure extract-method of what used to run AFTER lock acquisition inside
 * BackupDatabase::handle() — no behavior change from that extraction alone.
 * Lock acquisition/release stays the caller's responsibility (BackupDatabase
 * itself, or PatchApply, which holds one shared lock across the whole patch
 * operation instead of taking and releasing this same lock a second time).
 */
class DatabaseBackupService
{
    public function __construct(private readonly ProcessRunnerContract $runner) {}

    /**
     * @return string the full absolute path of the backup file just written
     *
     * @throws RuntimeException on any failure; nothing is left on disk in that case
     */
    public function backup(): string
    {
        $path = rtrim(config('master.backup.path'), DIRECTORY_SEPARATOR);
        $connection = config('database.connections.tenant');

        // Fail loudly instead of silently falling back to root@127.0.0.1
        // with an empty database name — that would "succeed" against the
        // wrong (or no) database.
        if ($connection === null || empty($connection['database'])) {
            throw new RuntimeException('the tenant database connection is not configured');
        }

        $command = $this->mysqldumpCommand($connection);

        // Password via MYSQL_PWD env var, never a CLI argument — a CLI arg is
        // visible to any other process on the host via `ps`.
        $result = $this->runner->run($command, ['MYSQL_PWD' => $connection['password'] ?? '']);

        if (! $result->successful()) {
            throw new RuntimeException(
                'mysqldump exited with a non-zero status; no backup file was written ('.$this->describeProcessFailure($result).')'
            );
        }

        $file = $path.'/'.app(BankConfig::class)->code().'-'.now()->format('Y_m_d_His').'.sql.gz';

        // umask 0077 masks out every group/other bit for whatever this creates —
        // file_put_contents()'s default 0666 request becomes 0600 from the
        // moment the file exists, avoiding a window at the host's default umask.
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

            throw new RuntimeException('mysqldump produced an empty dump; no backup file was kept');
        }

        $this->sweepRetention($path, $file);

        return $file;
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

    /**
     * N4: preserve the failing process's exit code and stderr through to the
     * exception message — the operator debugging a failed backup otherwise
     * has nothing to diagnose the actual root cause from.
     *
     * New Important finding (round 4): deliberately NEVER falls back to
     * stdout here, unlike DatabaseRestoreService's equivalent helper —
     * mysqldump's stdout IS the dump itself (real customer rows). A wrapper
     * script around mysqldump that fails with empty stderr would otherwise
     * leak real customer data into both console output and laravel.log.
     * Only stderr (or a fixed, generic fallback) is ever surfaced.
     */
    private function describeProcessFailure(ProcessRunResult $result): string
    {
        $detail = trim($result->errorOutput);

        return 'exit code '.$result->exitCode.($detail !== '' ? ": {$detail}" : ' (no stderr output)');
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
