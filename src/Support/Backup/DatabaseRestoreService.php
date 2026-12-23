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

        // C4: drop every table currently in the database BEFORE importing the
        // dump, so the restored schema is exactly what the dump describes —
        // nothing left over from whatever was applied (and is being undone)
        // since the dump was taken.
        $this->dropAllTables($connection);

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
     * Enumerates every table AND view in the tenant database via `mysql ...
     * --execute "SHOW FULL TABLES"` (through the same ProcessRunnerContract
     * as everything else here, so this stays fakeable in tests the same way)
     * and drops them all in one statement. FOREIGN_KEY_CHECKS is disabled for
     * the duration so table drop order never matters.
     *
     * N2: SHOW FULL TABLES (not plain SHOW TABLES) and a separate DROP VIEW
     * IF EXISTS are required because a plain DROP TABLE does not touch
     * views: a view created by a since-failed, since-rolled-back migration
     * would otherwise survive a "successful" rollback and then collide with
     * — and block — a later, corrected patch trying to recreate it.
     */
    private function dropAllTables(array $connection): void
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

        if ($tables === [] && $views === []) {
            return;
        }

        $statements = ['SET FOREIGN_KEY_CHECKS=0;'];

        if ($views !== []) {
            $statements[] = 'DROP VIEW IF EXISTS '.implode(', ', $this->quoteIdentifiers($views)).';';
        }

        if ($tables !== []) {
            $statements[] = 'DROP TABLE IF EXISTS '.implode(', ', $this->quoteIdentifiers($tables)).';';
        }

        $statements[] = 'SET FOREIGN_KEY_CHECKS=1;';

        $dropCommand = [
            ...$this->mysqlCommand($connection),
            '--execute', implode(' ', $statements),
            $connection['database'],
        ];

        $dropResult = $this->runner->run($dropCommand, ['MYSQL_PWD' => $connection['password'] ?? '']);

        if (! $dropResult->successful()) {
            throw new RuntimeException('could not drop existing tables/views before restore ('.$this->describeProcessFailure($dropResult).')');
        }
    }

    private function quoteIdentifiers(array $names): array
    {
        return array_map(fn (string $name) => '`'.str_replace('`', '``', $name).'`', $names);
    }

    /**
     * N4: preserve the failing process's exit code and stderr/stdout through
     * to the exception message — the operator debugging a failed/incomplete
     * rollback otherwise has nothing to diagnose the actual root cause from.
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

        return $command;
    }
}
