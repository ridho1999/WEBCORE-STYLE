<?php

namespace CoreBank\Master\Support\Backup;

use CoreBank\Master\Core\BankConfig;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Writes the tenant database to a gzipped dump. Lock acquisition/release is
 * the caller's responsibility (BackupDatabase itself, or PatchApply, which
 * holds one shared lock across the whole patch operation).
 *
 * Dump and restore are ONE contract: DatabaseRestoreService only removes what
 * the dump can bring back or what did not exist yet. Every dump therefore
 * starts with a SchemaInventory of what existed, and of whether the dump
 * itself recreates the routines and events in it.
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

        // 2026-12-26 audit finding (Fork A): the backup filename below is
        // built directly from BankConfig::code(), which this class never
        // validates itself -- unlike the canonical bank-code format check
        // already enforced elsewhere (GitHubRepoStubService::createRepo()).
        // Low real-world reachability (the config file comes from Portal's
        // own already-validated provisioning flow and lives on the bank's
        // own server), but defense-in-depth: a malformed code() -- e.g.
        // containing "/" or ".." -- must not be allowed to steer the
        // backup file path outside the intended backup directory. Fail
        // before any mysqldump process runs, not after.
        $bankCode = app(BankConfig::class)->code();

        if (! preg_match('/^[a-z0-9][a-z0-9-]*$/', $bankCode)) {
            throw new RuntimeException("Invalid bank code format: '{$bankCode}'; no backup was attempted");
        }

        $connection = DatabaseConnectionResolver::tenant();
        $client = new DatabaseClient($this->runner, $connection);
        $inventory = $this->takeInventory($client);

        $result = $this->runner->run(
            $this->mysqldumpCommand($client, $connection['database'], $inventory),
            $client->environment(),
        );

        if (! $result->successful()) {
            throw new RuntimeException(
                'mysqldump exited with a non-zero status; no backup file was written ('.$this->describeProcessFailure($result).')'
            );
        }

        // A process that exited 0 but was killed mid-write, or ran against
        // wrong credentials and produced nothing, must still be caught: a file
        // that restore would refuse is not a backup.
        if ($result->output === '') {
            throw new RuntimeException('mysqldump produced an empty dump; no backup file was written');
        }

        if (! SqlDump::isComplete(substr($result->output, -SqlDump::TAIL_BYTES))) {
            throw new RuntimeException('mysqldump produced an incomplete dump (no "Dump completed" marker); no backup file was written');
        }

        $file = $path.'/'.$bankCode.'-'.now()->format('Y_m_d_His').'.sql.gz';

        // umask 0077 masks out every group/other bit for whatever this creates —
        // file_put_contents()'s default 0666 request becomes 0600 from the
        // moment the file exists, avoiding a window at the host's default umask.
        $previousUmask = umask(0077);

        try {
            // Two gzip members in one file is standard gzip, and avoids
            // holding a second, concatenated copy of the whole dump in memory.
            $written = $this->write($file, gzencode($inventory?->toDumpComment() ?? ''), 0)
                && $this->write($file, gzencode($result->output), FILE_APPEND);
        } finally {
            umask($previousUmask);
        }

        if (! $written) {
            @unlink($file);

            throw new RuntimeException('the backup file could not be written completely (disk full?); no backup file was kept');
        }

        $this->sweepRetention($path, $file);

        return $file;
    }

    private function write(string $file, string $contents, int $flags): bool
    {
        return @file_put_contents($file, $contents, $flags) === strlen($contents);
    }

    /**
     * Records what exists, and decides whether this account can dump AND
     * recreate the routines and events.
     *
     * Requesting them unconditionally would break the backup itself: mysqldump
     * exits non-zero on the first routine whose body the account may not read
     * (even with ALL PRIVILEGES on the database, when someone else defined
     * it), and on --events without the EVENT privilege. And a dump that
     * contains one the account may not recreate aborts halfway through the
     * import. Such objects are left out and, because the inventory says so,
     * left untouched by a restore.
     *
     * Never throws: a missing `mysql` client must not cost the daily backup.
     */
    private function takeInventory(DatabaseClient $client): ?SchemaInventory
    {
        try {
            $inventory = $client->inventory();
            $grants = $client->grants();
            $eventsVisible = $client->execute('SHOW EVENTS')->successful();
        } catch (Throwable $e) {
            $this->warn('Database backup does not include stored routines or events: '.$e->getMessage());

            return null;
        }

        $routines = $inventory->objects('ROUTINE');
        $events = $inventory->objects('EVENT');

        $captured = $inventory->withCaptured(
            routines: $routines === [] || (
                ! in_array(false, array_column($routines, 'readable'), true)
                && $grants->allows('CREATE ROUTINE')
                && $grants->allows('ALTER ROUTINE')
                && $this->canRecreateDefiners($routines, $inventory, $grants)
                && (! $inventory->binlogRestrictsCreators
                    || ! in_array('FUNCTION', array_column($routines, 'type'), true)
                    || $grants->allowsGlobally('SUPER'))
            ),
            events: $eventsVisible && ($events === [] || $this->canRecreateDefiners($events, $inventory, $grants)),
        );

        if (! $grants->allows('TRIGGER')) {
            $this->warn('Database backup may lack triggers: the database account does not hold the TRIGGER privilege on the database, so it cannot see them. Restoring this backup will be refused if that would lose a trigger.');
        }

        foreach (['ROUTINE' => $routines, 'EVENT' => $events] as $kind => $objects) {
            if ($objects !== [] && ! $captured->isCaptured($kind)) {
                $this->warn(sprintf(
                    'Database backup does not include existing stored %ss (%s): the database account may not read or recreate them.',
                    strtolower($kind),
                    implode(', ', array_column($objects, 'name')),
                ));
            }
        }

        return $captured;
    }

    private function canRecreateDefiners(array $objects, SchemaInventory $inventory, DatabaseGrants $grants): bool
    {
        return array_diff(array_column($objects, 'definer'), [$inventory->user]) === []
            || $grants->allowsForeignDefiner($inventory->protectsSystemUsers);
    }

    private function mysqldumpCommand(DatabaseClient $client, string $database, ?SchemaInventory $inventory): array
    {
        return [
            config('master.backup.mysqldump_path'),
            ...$client->connectionArguments(),

            // Consistent non-locking snapshot: without --single-transaction, mysqldump
            // takes table locks on non-InnoDB-aware dumps, which is unacceptable
            // against the architecture spec's millions-of-rows tenant tables.
            // --quick streams rows instead of buffering the whole result set in memory.
            '--single-transaction',
            '--quick',

            // MySQL with GTIDs: by default the dump sets the server's own GTID
            // history, which that same server refuses to import (error 3546).
            // MariaDB's mysqldump has no such option; "loose-" makes it a
            // warning there instead of an error.
            '--loose-set-gtid-purged=OFF',

            // Stated explicitly so an option file on the host cannot turn them
            // around: the completion marker is a comment, and restore relies
            // on triggers, routines and events being present or absent exactly
            // as the inventory says.
            '--comments',
            '--triggers',
            $inventory?->routinesCaptured ? '--routines' : '--skip-routines',
            $inventory?->eventsCaptured ? '--events' : '--skip-events',

            $database,
        ];
    }

    private function warn(string $message): void
    {
        try {
            Log::warning($message);
        } catch (Throwable) {
            // A broken log sink must never cost the backup.
        }
    }

    /**
     * N4: preserve the failing process's exit code and stderr through to the
     * exception message — the operator debugging a failed backup otherwise
     * has nothing to diagnose the actual root cause from.
     *
     * Deliberately NEVER falls back to stdout: mysqldump's stdout IS the dump
     * itself (real customer rows), and this text reaches both console output
     * and laravel.log.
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
