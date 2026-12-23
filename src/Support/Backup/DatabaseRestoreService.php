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
            throw new RuntimeException('backup file is corrupt or truncated');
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
            throw new RuntimeException('mysql exited with a non-zero status while restoring the dump');
        }
    }

    /**
     * Enumerates every table in the tenant database via `mysql ... --execute
     * "SHOW TABLES"` (through the same ProcessRunnerContract as everything
     * else here, so this stays fakeable in tests the same way) and drops them
     * all in one statement. FOREIGN_KEY_CHECKS is disabled for the duration so
     * table drop order never matters.
     */
    private function dropAllTables(array $connection): void
    {
        $listCommand = [
            ...$this->mysqlCommand($connection),
            '--batch', '--skip-column-names',
            '--execute', 'SHOW TABLES',
            $connection['database'],
        ];

        $listResult = $this->runner->run($listCommand, ['MYSQL_PWD' => $connection['password'] ?? '']);

        if (! $listResult->successful()) {
            throw new RuntimeException('could not enumerate existing tables before restore');
        }

        $tables = array_values(array_filter(array_map('trim', explode("\n", $listResult->output))));

        if ($tables === []) {
            return;
        }

        $quoted = array_map(fn (string $table) => '`'.str_replace('`', '``', $table).'`', $tables);
        $dropStatement = 'SET FOREIGN_KEY_CHECKS=0; DROP TABLE IF EXISTS '.implode(', ', $quoted).'; SET FOREIGN_KEY_CHECKS=1;';

        $dropCommand = [
            ...$this->mysqlCommand($connection),
            '--execute', $dropStatement,
            $connection['database'],
        ];

        $dropResult = $this->runner->run($dropCommand, ['MYSQL_PWD' => $connection['password'] ?? '']);

        if (! $dropResult->successful()) {
            throw new RuntimeException('could not drop existing tables before restore');
        }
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
