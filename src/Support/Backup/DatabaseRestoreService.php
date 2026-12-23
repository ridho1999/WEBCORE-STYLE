<?php

namespace CoreBank\Master\Support\Backup;

use RuntimeException;

/**
 * Returns the tenant database to the state a dump describes.
 *
 * C4: tables and views are dropped before the import, so nothing a
 * since-undone migration created survives next to the restored schema. The
 * dump always recreates every table and view, so dropping all of them is safe.
 * Their triggers go with them, and mysqldump silently leaves out triggers the
 * account may not see: a restore that could lose one is refused.
 *
 * Routines and events are different: whether the dump recreates them depends
 * on what the account that took it was allowed to read. They are only dropped
 * when the dump's SchemaInventory proves they were created after it. One that
 * predates the dump is left alone if its definition is unchanged: dropping it,
 * even to recreate it identically, would delete the EXECUTE privileges other
 * accounts hold on it. Only a changed or missing one is taken from the dump.
 *
 * Every check runs in plan(), before the first destructive statement. The two
 * drops are ordered so that the one more likely to be refused — routines and
 * events, error 1370/1044 — runs while all tables still exist.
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
    public function restore(string $filename): RestoreResult
    {
        $plan = $this->plan($filename);

        $filter = $this->writeFilter($plan->filter);

        try {
            $this->dropCreatedSinceDump($plan);
            $this->dropTablesAndViews($plan);
            $this->import($plan, $filename, $filter);
        } finally {
            if ($filter !== null) {
                @unlink($filter);
            }
        }

        return $plan->result;
    }

    /**
     * Runs every check restore() would run, without changing anything, so a
     * caller about to modify the database can find out first whether it could
     * be rolled back.
     *
     * @return list<string> limitations the operator should know about
     *
     * @throws RuntimeException when the dump could not be restored
     */
    public function assertRestorable(string $filename): array
    {
        $plan = $this->plan($filename);

        // A failed inspection must not pass for "there is nothing there": the
        // rollback could then not notice a routine the patch removed.
        if ($plan->inventory === null) {
            throw new RuntimeException('the backup could not record which stored routines and events exist (see the log)');
        }

        $limitations = [];

        foreach (['ROUTINE', 'EVENT'] as $kind) {
            $names = array_column($plan->inventory->objects($kind), 'name');

            if ($names !== [] && ! $plan->inventory->isCaptured($kind)) {
                $limitations[] = sprintf(
                    'The database account may not read or recreate the existing stored %ss (%s). A rollback leaves them as they are, but cannot undo a change this patch makes to them.',
                    strtolower($kind),
                    implode(', ', $names),
                );
            }
        }

        return $limitations;
    }

    private function plan(string $filename): RestorePlan
    {
        $file = $this->validatedPath($filename);
        $connection = DatabaseConnectionResolver::tenant();
        $this->assertUsableDump($file, $filename);

        $client = new DatabaseClient($this->runner, $connection);
        $dumped = SchemaInventory::fromDumpFile($file);

        [$tables, $views] = $client->tablesAndViews();
        $current = $client->inventory();
        $grants = $client->grants();

        $contents = $this->contents($file);

        $this->assertImportPermitted($contents, $current, $grants);
        $this->assertTriggersInDump($contents, $dumped, $current);

        [$unchanged, $recreated] = $this->compareRoutines($contents, $dumped, $current);

        return new RestorePlan(
            $file,
            $connection['database'],
            $client,
            $dumped,
            $tables,
            $views,
            $dumped === null ? [] : $this->createdSince($dumped, $current),
            $this->importFilter($contents, $unchanged),
            new RestoreResult($this->unrestorable($dumped, $current), $recreated),
        );
    }

    private function validatedPath(string $filename): string
    {
        $base = realpath(config('master.backup.path'));

        // realpath() on both sides (not just the candidate) so a symlink/
        // relative segment in the configured path itself doesn't make the
        // prefix check wrong.
        $candidate = $base === false ? false : realpath($base.'/'.$filename);

        if ($base === false || $candidate === false || ! str_starts_with($candidate, rtrim($base, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR)) {
            throw new RuntimeException('invalid backup file: must exist inside the configured backup directory');
        }

        // N3: PatchApply's file snapshots (tar.gz) live in this SAME directory
        // and are valid gzip streams too.
        if (! preg_match('/\.sql\.gz$/', $filename) || str_starts_with(basename($filename), 'patch-file-snapshot-')) {
            throw new RuntimeException(
                "refusing to restore \"{$filename}\": expected a database dump (*.sql.gz), not a file snapshot or other archive"
            );
        }

        return $candidate;
    }

    /**
     * The restore pipe's own exit status would only reveal a bad file after
     * the database had already been emptied.
     */
    private function assertUsableDump(string $file, string $filename): void
    {
        $integrity = $this->runner->run(['gunzip', '-t', $file]);

        if (! $integrity->successful()) {
            throw new RuntimeException('backup file is corrupt or truncated ('.DatabaseClient::describeFailure($integrity).')');
        }

        // A valid gzip stream can still hold anything: a renamed archive...
        $head = $this->runner->run(['bash', '-c', sprintf('gunzip -c %s 2>/dev/null | head -c 4096', escapeshellarg($file))]);

        if (! $head->successful() || ! SqlDump::looksLikeSql($head->output)) {
            throw new RuntimeException("refusing to restore \"{$filename}\": decompressed content does not look like a SQL dump");
        }

        // ...or a dump that stops early, even right after its header.
        $tail = $this->runner->run(['bash', '-c', sprintf('gunzip -c %s 2>/dev/null | tail -c %d', escapeshellarg($file), SqlDump::TAIL_BYTES)]);

        if (! $tail->successful() || ! SqlDump::isComplete($tail->output)) {
            throw new RuntimeException("refusing to restore \"{$filename}\": the dump is incomplete (it does not end with mysqldump's \"Dump completed\" marker)");
        }
    }

    private function contents(string $file): DumpContents
    {
        // grep exits 1 when nothing matches, which is a valid answer here.
        $result = $this->runner->run(['bash', '-c', sprintf(
            'set -o pipefail; gunzip -c %s | { LC_ALL=C grep -aiE -A%d %s || [ $? -eq 1 ]; }',
            escapeshellarg($file),
            DumpContents::CONTEXT_LINES,
            escapeshellarg(DumpContents::PATTERN),
        )]);

        if (! $result->successful()) {
            // No output in the message: it could quote the dump.
            throw new RuntimeException("could not inspect the dump (exit code {$result->exitCode}); nothing was dropped");
        }

        return new DumpContents($result->output);
    }

    /**
     * An import that is refused halfway leaves the database without most of
     * its tables, so everything it needs must be confirmed before that. "Cannot
     * tell" is refused exactly like "no".
     */
    private function assertImportPermitted(DumpContents $contents, SchemaInventory $current, DatabaseGrants $grants): void
    {
        $privileges = ['SELECT', 'CREATE', 'DROP', 'ALTER', 'INSERT', 'LOCK TABLES'];

        if ($contents->has('VIEW')) {
            $privileges[] = 'CREATE VIEW';
        }

        if ($contents->has('ROUTINE')) {
            array_push($privileges, 'CREATE ROUTINE', 'ALTER ROUTINE');
        }

        if ($contents->has('EVENT')) {
            $privileges[] = 'EVENT';
        }

        // MariaDB does not enforce it; MySQL does, even with FOREIGN_KEY_CHECKS=0.
        if ($contents->has('FOREIGN KEY') && ! $current->isMariaDb) {
            $privileges[] = 'REFERENCES';
        }

        $missing = array_values(array_filter($privileges, fn (string $privilege) => ! $grants->allows($privilege)));

        if ($contents->has('FOREIGN KEY ELSEWHERE') && ! $current->isMariaDb && ! $grants->allowsGlobally('REFERENCES')) {
            $missing[] = 'REFERENCES on *.*, for a foreign key to a table in another database';
        }

        if (! $grants->allows('TRIGGER')) {
            $missing[] = 'TRIGGER (without it, existing triggers cannot be seen, are missing from backups, and would be lost)';
        }

        $foreign = $contents->foreignDefiners($current->user);

        if ($foreign !== [] && ! $grants->allowsForeignDefiner($current->protectsSystemUsers)) {
            $missing[] = ($current->protectsSystemUsers ? 'SET_USER_ID (or SET_ANY_DEFINER) and SYSTEM_USER' : 'SUPER or SET USER')
                .' on *.*, to recreate objects owned by another DEFINER: '.implode(', ', $foreign);
        }

        if ($current->binlogRestrictsCreators && ($contents->has('TRIGGER') || $contents->has('FUNCTION')) && ! $grants->allowsGlobally('SUPER')) {
            $missing[] = 'SUPER on *.* (or log_bin_trust_function_creators=1 on the server), to recreate triggers and functions';
        }

        if ($missing !== []) {
            throw new RuntimeException(
                "the database account {$current->user} could not safely restore this dump, so nothing was dropped. Missing privileges: "
                .implode('; ', $missing)
                .'. They must be granted directly to this account and on the whole database: a MySQL role, a grant on single tables, or a second, narrower database grant without them does not count'
            );
        }
    }

    /**
     * Holding TRIGGER now does not mean the account that took the dump did.
     * Dropping the tables would destroy every trigger such a dump lacks.
     */
    private function assertTriggersInDump(DumpContents $contents, ?SchemaInventory $dumped, SchemaInventory $current): void
    {
        $atRisk = array_filter(
            array_diff_key($current->objects('TRIGGER'), $dumped?->objects('TRIGGER') ?? []),
            // One created after the dump is supposed to go; without an
            // inventory that cannot be told apart, so it is refused as well.
            fn (array $trigger) => $dumped === null ? ! $contents->hasTrigger($trigger['name']) : $trigger['created'] < $dumped->takenAt,
        );

        if ($atRisk !== []) {
            throw new RuntimeException(
                'nothing was dropped, because this dump does not contain these existing triggers and restoring it would lose them: '
                .implode(', ', array_column($atRisk, 'name'))
                .'. Use a dump taken with the TRIGGER privilege, or save their definitions, drop them yourself and retry'
            );
        }
    }

    /**
     * @return array{0: list<array>, 1: list<string>} [routines to leave alone, names of routines that lose their grants]
     */
    private function compareRoutines(DumpContents $contents, ?SchemaInventory $dumped, SchemaInventory $current): array
    {
        if (! $contents->has('ROUTINE')) {
            return [[], []];
        }

        $now = $current->routineUnits();

        if (! $dumped?->routinesCaptured) {
            // Someone else's dump: nothing to compare with, so all are replaced.
            return [[], array_values(array_unique(array_column($current->objects('ROUTINE'), 'name')))];
        }

        $unchanged = [];
        $recreated = [];

        foreach ($dumped->routineUnits() as $key => $unit) {
            $sameFingerprint = $unit['fingerprint'] !== '' && $unit['fingerprint'] === ($now[$key]['fingerprint'] ?? '');

            // information_schema's ROUTINE_DEFINITION is lossy (truncated at a
            // NUL byte, multi-byte characters replaced with '?', string
            // literals re-escaped), so two different bodies can fingerprint
            // the same. created/altered are exact server timestamps: require
            // both to match too before trusting the fingerprint enough to
            // leave a routine alone.
            $same = $sameFingerprint
                && array_column($unit['objects'], 'created') === array_column($now[$key]['objects'] ?? [], 'created')
                && array_column($unit['objects'], 'altered') === array_column($now[$key]['objects'] ?? [], 'altered');

            if ($same) {
                array_push($unchanged, ...$unit['objects']);
            }

            // Identical but younger: the patch itself dropped and recreated it.
            if (! $same || array_column($unit['objects'], 'created') !== array_column($now[$key]['objects'] ?? [], 'created')) {
                $recreated[] = $unit['objects'][0]['name'];
            }
        }

        return [$unchanged, $recreated];
    }

    /**
     * A sed script. Both parts only match whole lines mysqldump itself writes;
     * row data never starts a line with them.
     *
     * @param  list<array>  $unchanged
     */
    private function importFilter(DumpContents $contents, array $unchanged): string
    {
        $script = '';

        if ($contents->has('GTID')) {
            // Older dumps from a MySQL server with GTIDs carry that server's
            // GTID history, which it refuses to import (error 3546), and switch
            // off binary logging, which would hide the restore from replicas.
            $script .= <<<'SED'
                /^SET @@GLOBAL\.GTID_PURGED=/ {
                :gtid
                /;[[:space:]]*$/! {
                N
                b gtid
                }
                d
                }
                /^SET @@SESSION\.SQL_LOG_BIN/d
                /^SET @MYSQLDUMP_TEMP_LOG_BIN/d

                SED;
        }

        if ($unchanged !== []) {
            $drops = implode('|', array_map(
                fn (array $routine) => $routine['type'].' IF EXISTS '.preg_replace('~[][\\\\/.{}()*+?^$|]~', '\\\\$0', DatabaseClient::quoteIdentifier($routine['name'])),
                $unchanged,
            ));
            $drop = '/^\/\*!50003 DROP ('.$drops.') \*\/;$/';

            // From a routine's DROP line to the end of its CREATE, keep only
            // the session settings in between, which later lines undo.
            $script .= <<<SED
                /^-- Dumping routines for database /,\$ {
                {$drop},/^DELIMITER ;\$/ {
                {$drop}d
                /^DELIMITER ;;\$/,/^DELIMITER ;\$/d
                }
                }

                SED;
        }

        return $script;
    }

    /**
     * Not in the inventory is not enough: the account that took the dump may
     * simply not have been able to see it. Only one that is also younger than
     * the dump was certainly not there before.
     *
     * @return list<array>
     */
    private function createdSince(SchemaInventory $dumped, SchemaInventory $current): array
    {
        return array_values(array_filter(
            array_diff_key($current->objects('ROUTINE', 'EVENT'), $dumped->objects('ROUTINE', 'EVENT')),
            fn (array $object) => $object['created'] >= $dumped->takenAt,
        ));
    }

    /** @return list<string> */
    private function unrestorable(?SchemaInventory $dumped, SchemaInventory $current): array
    {
        $now = $current->objects('ROUTINE', 'EVENT');

        if ($dumped === null) {
            return $now === [] ? [] : [
                'the backup does not record stored routines or events, so the existing ones were left untouched: '.implode(', ', array_column($now, 'name')),
            ];
        }

        $unrestorable = [];

        foreach ($dumped->objects('ROUTINE', 'EVENT') as $key => $object) {
            if ($dumped->isCaptured($object['kind'])) {
                continue;
            }

            $label = 'stored '.strtolower($object['kind'])." {$object['name']}";

            if (! isset($now[$key])) {
                $unrestorable[] = "{$label} no longer exists, and the backup does not contain its definition";
            } elseif ($now[$key]['altered'] !== $object['altered']) {
                $unrestorable[] = "{$label} was changed after the backup, and the backup does not contain its original definition";
            }
        }

        return $unrestorable;
    }

    private function dropCreatedSinceDump(RestorePlan $plan): void
    {
        if ($plan->createdSinceDump === []) {
            return;
        }

        $statements = array_map(function (array $object): string {
            $name = DatabaseClient::quoteIdentifier($object['name']);

            return match ($object['kind'] === 'EVENT' ? 'EVENT' : $object['type']) {
                'EVENT' => "DROP EVENT IF EXISTS {$name};",
                'FUNCTION' => "DROP FUNCTION IF EXISTS {$name};",
                // MariaDB only parses package DDL in Oracle mode.
                'PACKAGE' => "SET @master_sql_mode = @@sql_mode; SET sql_mode = ORACLE; DROP PACKAGE IF EXISTS {$name}; SET sql_mode = @master_sql_mode;",
                'PACKAGE BODY' => "SET @master_sql_mode = @@sql_mode; SET sql_mode = ORACLE; DROP PACKAGE BODY IF EXISTS {$name}; SET sql_mode = @master_sql_mode;",
                default => "DROP PROCEDURE IF EXISTS {$name};",
            };
        }, $plan->createdSinceDump);

        $result = $plan->client->execute(implode(' ', $statements));

        if (! $result->successful()) {
            throw new RuntimeException(
                'could not drop the stored routines/events created since the backup; no table or view was dropped ('.DatabaseClient::describeFailure($result).')'
            );
        }
    }

    private function dropTablesAndViews(RestorePlan $plan): void
    {
        if ($plan->tables === [] && $plan->views === []) {
            return;
        }

        // FOREIGN_KEY_CHECKS is off so table drop order never matters. Views
        // first: if this fails on a held lock, no table data has been lost.
        $statements = ['SET FOREIGN_KEY_CHECKS=0;'];

        if ($plan->views !== []) {
            $statements[] = 'DROP VIEW IF EXISTS '.$this->identifierList($plan->views).';';
        }

        if ($plan->tables !== []) {
            $statements[] = 'DROP TABLE IF EXISTS '.$this->identifierList($plan->tables).';';
        }

        $statements[] = 'SET FOREIGN_KEY_CHECKS=1;';

        $result = $plan->client->execute(implode(' ', $statements));

        if (! $result->successful()) {
            throw new RuntimeException('could not drop existing tables/views before restore ('.DatabaseClient::describeFailure($result).')');
        }
    }

    private function identifierList(array $names): string
    {
        return implode(', ', array_map([DatabaseClient::class, 'quoteIdentifier'], $names));
    }

    /**
     * A file, not an argument: with thousands of routines the script would
     * exceed the kernel's argument limit. Written before anything is dropped.
     */
    private function writeFilter(string $script): ?string
    {
        if ($script === '') {
            return null;
        }

        $file = tempnam(sys_get_temp_dir(), 'master-restore-');

        if ($file === false || file_put_contents($file, $script) !== strlen($script)) {
            throw new RuntimeException('could not write a temporary file, so nothing was dropped');
        }

        return $file;
    }

    private function import(RestorePlan $plan, string $filename, ?string $filter): void
    {
        // Dijalankan lewat shell (bukan Process array murni) karena di sinilah
        // file gzip perlu benar-benar di-pipe sebagai stdin ke client mysql —
        // ProcessRunnerContract tidak mengekspos parameter input terpisah.
        //
        // `set -o pipefail` memastikan status exit shell ini adalah status
        // exit PERTAMA yang gagal di pipeline (gunzip ATAU mysql), bukan cuma
        // status exit mysql seperti bash default.
        $shell = sprintf(
            'set -o pipefail; gunzip -c %s |%s %s',
            escapeshellarg($plan->file),
            $filter === null ? '' : ' LC_ALL=C sed -E -f '.escapeshellarg($filter).' |',
            implode(' ', array_map('escapeshellarg', [...$plan->client->command(), $plan->database]))
        );

        $result = $this->runner->run(['bash', '-c', $shell], $plan->client->environment());

        if (! $result->successful()) {
            throw new RuntimeException(
                'mysql exited with a non-zero status while restoring the dump, so the database is incomplete; '
                ."fix the cause and run master:backup-restore {$filename} again (".$this->describeImportFailure($result).')'
            );
        }
    }

    /**
     * MariaDB's client echoes the failing statement to stderr — for an import
     * that is an INSERT full of customer rows, which must never reach console
     * output or laravel.log. Only the server's own error line is kept, without
     * its text for errors that quote the data itself: SQLSTATE 22/23, syntax
     * errors (1064) and incorrect values (1366, 1525).
     */
    private function describeImportFailure(ProcessRunResult $result): string
    {
        $description = "exit code {$result->exitCode}";

        if (preg_match_all('/^(ERROR (\d+) \((\w+)\)[^:\n]*):?([^\n]*)$/m', $result->errorOutput, $matches, PREG_SET_ORDER)) {
            [, $code, $number, $state, $text] = end($matches);
            $quotesData = in_array(substr($state, 0, 2), ['22', '23'], true) || in_array($number, ['1064', '1366', '1525'], true);

            return "{$description}: {$code}".($quotesData ? '' : ":{$text}");
        }

        if (preg_match('/^(?:gzip|gunzip|sed|bash|mysql|mariadb):[^\n]*$/m', $result->errorOutput, $match)) {
            return "{$description}: {$match[0]}";
        }

        return "{$description} (the client's error output is withheld because it may contain customer data)";
    }
}
