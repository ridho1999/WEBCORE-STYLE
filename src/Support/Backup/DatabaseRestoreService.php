<?php

namespace CoreBank\Master\Support\Backup;

use RuntimeException;

/**
 * Extracted from BackupRestore::handle() (same reasoning as
 * DatabaseBackupService), with one behavior ADDITION ruled for in this round
 * of review (C4): every table currently in the tenant database is dropped
 * before the dump is imported, so a restore always leaves the schema in
 * exactly the state the dump describes — never a mix of old and new tables
 * (e.g. a table a later, since-rolled-back migration created, which the dump
 * predates and therefore never mentions, would otherwise survive the
 * "restore" untouched).
 */
class DatabaseRestoreService
{
    public function __construct(private readonly ProcessRunnerContract $runner) {}

    /**
     * @param  string  $filename  filename only (not a path) — must exist directly
     *                            inside config('master.backup.path')
     *
     * @throws RuntimeException on any failure
     */
    public function restore(string $filename): void
    {
        $path = config('master.backup.path');
        $base = realpath($path);

        // realpath() on both sides (not just the candidate) so a symlink/
        // relative segment in $path itself doesn't make the prefix check wrong.
        $candidate = $base === false ? false : realpath($base.'/'.$filename);

        if ($base === false || $candidate === false || ! str_starts_with($candidate, rtrim($base, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR)) {
            throw new RuntimeException('invalid backup file: must exist inside the configured backup directory');
        }

        // N3: a patch-apply file-snapshot tar.gz (written by PatchApply's own
        // rollback mechanism, see PatchApply::snapshotFiles()) lives in this
        // SAME directory and also passes `gunzip -t` (both are simply gzip
        // streams) — restoring one here would drop every table in the
        // database and then fail outright importing a tar archive as SQL,
        // where the previous code failed only AFTER already dropping
        // everything. Dumps and snapshots use distinct, well-known filename
        // patterns (see DatabaseBackupService::backup() and
        // PatchApply::$snapshotPath), so refuse anything that doesn't match
        // a genuine dump's pattern before touching the database at all.
        if (! preg_match('/\.sql\.gz$/', $filename) || str_starts_with(basename($filename), 'patch-file-snapshot-')) {
            throw new RuntimeException(
                "refusing to restore \"{$filename}\": expected a database dump (*.sql.gz), not a file snapshot or other archive"
            );
        }

        $connection = config('database.connections.tenant');

        // Fail loudly instead of silently falling back to root@127.0.0.1 with
        // an empty database name — that would restore into the wrong (or no)
        // database without a word of warning.
        if ($connection === null || empty($connection['database'])) {
            throw new RuntimeException('the tenant database connection is not configured');
        }

        // Validate the gzip stream's integrity BEFORE touching the database at
        // all. This catches a truncated/corrupt backup file up front — relying
        // on the restore pipe's own exit status alone would only catch it
        // *after* mysql had already applied a partial dump.
        $integrity = $this->runner->run(['gunzip', '-t', $candidate]);

        if (! $integrity->successful()) {
            throw new RuntimeException('backup file is corrupt or truncated ('.$this->describeProcessFailure($integrity).')');
        }

        // Minor finding (round 4): the filename pattern check above only
        // catches a MISNAMED file — a file that was simply renamed to
        // "*.sql.gz" (a renamed file-snapshot, or any other archive) still
        // passes both that check and `gunzip -t` (both are valid gzip
        // streams). A genuinely EMPTY dump (a truncated/corrupt backup whose
        // gzip wrapper still happens to be intact) would also sail through
        // both checks and then "successfully" wipe the database and import
        // nothing, which would misreport SUCCESS. Sniff a small decompressed
        // prefix and confirm it actually looks like SQL content before
        // touching the database at all.
        $sniff = $this->runner->run(['bash', '-c', sprintf('gunzip -c %s 2>/dev/null | head -c 4096', escapeshellarg($candidate))]);

        if (! $sniff->successful() || ! $this->looksLikeSqlDump($sniff->output)) {
            throw new RuntimeException(
                "refusing to restore \"{$filename}\": decompressed content does not look like a SQL dump"
            );
        }

        // C4/N2/minor-5: drop every table, view, procedure, and function
        // currently in the database BEFORE importing the dump, so the
        // restored schema is exactly what the dump describes — nothing left
        // over from whatever was applied (and is being undone) since the
        // dump was taken.
        $this->dropExistingSchemaObjects($connection);

        // Dijalankan lewat shell (bukan Process array murni) karena di sinilah
        // file gzip perlu benar-benar di-pipe sebagai stdin ke client mysql —
        // ProcessRunnerContract tidak mengekspos parameter input terpisah.
        //
        // `set -o pipefail` memastikan status exit shell ini adalah status
        // exit PERTAMA yang gagal di pipeline (gunzip ATAU mysql), bukan cuma
        // status exit mysql seperti bash default.
        $shell = sprintf(
            'set -o pipefail; gunzip -c %s | %s',
            escapeshellarg($candidate),
            implode(' ', array_map('escapeshellarg', [...$this->mysqlCommand($connection), $connection['database']]))
        );

        // Password via MYSQL_PWD env var, never a CLI argument — a CLI arg is
        // visible to any other process on the host via `ps`.
        $result = $this->runner->run(['bash', '-c', $shell], ['MYSQL_PWD' => $connection['password'] ?? '']);

        if (! $result->successful()) {
            throw new RuntimeException('mysql exited with a non-zero status while restoring the dump ('.$this->describeProcessFailure($result).')');
        }
    }

    /**
     * A conservative, cheap sniff of a decompressed prefix: real mysqldump
     * output always starts with a `-- MySQL dump`/`-- MariaDB dump` header
     * comment (unless `--skip-comments` was used, which this codebase's own
     * DatabaseBackupService never passes), or at minimum some other
     * SQL/DDL-shaped text. Empty content, or content that looks like
     * anything else (a tar header, random bytes), is rejected.
     */
    private function looksLikeSqlDump(string $head): bool
    {
        $head = ltrim($head);

        if ($head === '') {
            return false;
        }

        return str_contains($head, '-- MySQL dump')
            || str_contains($head, '-- MariaDB dump')
            || preg_match('/^(--|\/\*|CREATE\s|INSERT\s|DROP\s|LOCK\s|UNLOCK\s|SET\s)/i', $head) === 1;
    }

    /**
     * Enumerates every table, view, stored procedure, and stored function in
     * the tenant database (through the same ProcessRunnerContract as
     * everything else here, so this stays fakeable in tests the same way)
     * and drops them all in one statement batch. FOREIGN_KEY_CHECKS is
     * disabled for the duration so table drop order never matters.
     *
     * N2: SHOW FULL TABLES (not plain SHOW TABLES) and a separate DROP VIEW
     * IF EXISTS are required because a plain DROP TABLE does not touch
     * views. Minor finding (round 4): the same gap exists one level further
     * for stored procedures/functions — DROP PROCEDURE/FUNCTION don't
     * support a comma list, so each gets its own statement.
     */
    private function dropExistingSchemaObjects(array $connection): void
    {
        $listCommand = [
            ...$this->mysqlCommand($connection),
            '--batch', '--skip-column-names',
            '--execute', 'SHOW FULL TABLES',
            $connection['database'],
        ];

        $listResult = $this->runner->run($listCommand, ['MYSQL_PWD' => $connection['password'] ?? '']);

        if (! $listResult->successful()) {
            throw new RuntimeException('could not enumerate existing tables before restore ('.$this->describeProcessFailure($listResult).')');
        }

        $tables = [];
        $views = [];

        foreach (explode("\n", $listResult->output) as $line) {
            $line = trim($line);

            if ($line === '') {
                continue;
            }

            // SHOW FULL TABLES yields "<name>\t<type>" with --batch
            // --skip-column-names; a plain SHOW TABLES-shaped fake result
            // (no tab, used by existing tests) simply has no second column
            // and defaults safely to a base table.
            $columns = explode("\t", $line);
            $type = $columns[1] ?? 'BASE TABLE';

            if (strtoupper($type) === 'VIEW') {
                $views[] = $columns[0];
            } else {
                $tables[] = $columns[0];
            }
        }

        $routineListCommand = [
            ...$this->mysqlCommand($connection),
            '--batch', '--skip-column-names',
            '--execute', 'SELECT ROUTINE_NAME, ROUTINE_TYPE FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA = DATABASE()',
            $connection['database'],
        ];

        $routineListResult = $this->runner->run($routineListCommand, ['MYSQL_PWD' => $connection['password'] ?? '']);

        if (! $routineListResult->successful()) {
            throw new RuntimeException('could not enumerate existing stored routines before restore ('.$this->describeProcessFailure($routineListResult).')');
        }

        $procedures = [];
        $functions = [];

        foreach (explode("\n", $routineListResult->output) as $line) {
            $line = trim($line);

            if ($line === '') {
                continue;
            }

            $columns = explode("\t", $line);
            $type = strtoupper($columns[1] ?? '');

            if ($type === 'FUNCTION') {
                $functions[] = $columns[0];
            } else {
                $procedures[] = $columns[0];
            }
        }

        if ($tables === [] && $views === [] && $procedures === [] && $functions === []) {
            return;
        }

        $statements = ['SET FOREIGN_KEY_CHECKS=0;'];

        if ($views !== []) {
            $statements[] = 'DROP VIEW IF EXISTS '.implode(', ', $this->quoteIdentifiers($views)).';';
        }

        if ($tables !== []) {
            $statements[] = 'DROP TABLE IF EXISTS '.implode(', ', $this->quoteIdentifiers($tables)).';';
        }

        // DROP PROCEDURE/FUNCTION don't support a comma-separated list like
        // DROP TABLE/VIEW do — each needs its own statement.
        foreach ($procedures as $name) {
            $statements[] = 'DROP PROCEDURE IF EXISTS '.$this->quoteIdentifier($name).';';
        }

        foreach ($functions as $name) {
            $statements[] = 'DROP FUNCTION IF EXISTS '.$this->quoteIdentifier($name).';';
        }

        $statements[] = 'SET FOREIGN_KEY_CHECKS=1;';

        $dropCommand = [
            ...$this->mysqlCommand($connection),
            '--execute', implode(' ', $statements),
            $connection['database'],
        ];

        $dropResult = $this->runner->run($dropCommand, ['MYSQL_PWD' => $connection['password'] ?? '']);

        if (! $dropResult->successful()) {
            throw new RuntimeException('could not drop existing tables/views/routines before restore ('.$this->describeProcessFailure($dropResult).')');
        }
    }

    private function quoteIdentifiers(array $names): array
    {
        return array_map([$this, 'quoteIdentifier'], $names);
    }

    private function quoteIdentifier(string $name): string
    {
        return '`'.str_replace('`', '``', $name).'`';
    }

    /**
     * N4: preserve the failing process's exit code and stderr/stdout through
     * to the exception message — the operator debugging a failed/incomplete
     * rollback otherwise has nothing to diagnose the actual root cause from.
     * Unlike DatabaseBackupService's version of this helper, falling back to
     * stdout here is safe: every command this service runs either produces
     * no meaningful stdout on failure, or (SHOW FULL TABLES / the routine
     * list) only ever returns schema metadata (table/routine NAMES), never
     * customer row data.
     */
    private function describeProcessFailure(ProcessRunResult $result): string
    {
        $detail = trim($result->errorOutput) !== '' ? trim($result->errorOutput) : trim($result->output);

        return 'exit code '.$result->exitCode.($detail !== '' ? ": {$detail}" : '');
    }

    /**
     * Build the mysql client argv (WITHOUT the trailing database name — call
     * sites append that themselves, since some need it in the middle of a
     * larger option list rather than strictly last), branching on whichever
     * connection method the tenant connection actually configures: a unix
     * socket, or a host (with an optional port) — the two are mutually
     * exclusive, standard MySQL CLI connection methods, so we never send both.
     * Every element still passes through escapeshellarg() at the restore-pipe
     * call site before it's joined into the shell string there.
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

        // N6: bound how long any single statement in this mysql session can
        // wait on a metadata/row lock held by some OTHER session (a stuck
        // migration transaction, a replica, a manual admin transaction)
        // before giving up with a clean MySQL error — rather than hanging
        // this whole restore (and the shared lock it's running under)
        // indefinitely. Does not touch, kill, or wait on anything outside
        // this one client session.
        $lockWaitTimeout = (int) config('master.backup.lock_wait_timeout', 5);
        $command[] = '--init-command';
        $command[] = "SET SESSION lock_wait_timeout={$lockWaitTimeout}";

        return $command;
    }
}
