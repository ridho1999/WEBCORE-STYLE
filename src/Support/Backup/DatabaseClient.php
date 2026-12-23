<?php

namespace CoreBank\Master\Support\Backup;

use RuntimeException;

/**
 * Runs the `mysql` command-line client against one resolved connection, and
 * knows how to ask it what is in the database. Shared by backup and restore so
 * both build their arguments, and see the schema, the same way.
 */
final class DatabaseClient
{
    public function __construct(private readonly ProcessRunnerContract $runner, private readonly array $connection) {}

    /**
     * Branches on whichever connection method is configured: a unix socket, or
     * a host with an optional port. The two are mutually exclusive, standard
     * client options, so never both.
     *
     * @return list<string> arguments shared by `mysql` and `mysqldump`
     */
    public function connectionArguments(): array
    {
        if (! empty($this->connection['unix_socket'])) {
            $arguments = ['--socket', $this->connection['unix_socket']];
        } else {
            $arguments = ['--host', $this->connection['host'] ?? '127.0.0.1'];

            if (! empty($this->connection['port'])) {
                array_push($arguments, '--port', (string) $this->connection['port']);
            }
        }

        return [...$arguments, '--user', (string) ($this->connection['username'] ?? 'root')];
    }

    /**
     * The password travels via MYSQL_PWD, never as a CLI argument — an
     * argument is visible to any other process on the host via `ps`.
     */
    public function environment(): array
    {
        return ['MYSQL_PWD' => (string) ($this->connection['password'] ?? '')];
    }

    /**
     * The client argv WITHOUT the trailing database name.
     *
     * N6: lock_wait_timeout bounds how long any single statement can wait on a
     * lock held by some OTHER session (a stuck transaction, a replica, an
     * admin) before failing cleanly, rather than hanging the whole restore and
     * the shared lock it runs under.
     */
    public function command(): array
    {
        $lockWaitTimeout = (int) config('master.backup.lock_wait_timeout', 5);

        return [
            config('master.backup.mysql_path'),
            ...$this->connectionArguments(),
            '--init-command', "SET SESSION lock_wait_timeout={$lockWaitTimeout}",
        ];
    }

    public function execute(string $sql): ProcessRunResult
    {
        return $this->runner->run([
            ...$this->command(),
            '--default-character-set=utf8mb4', '--batch', '--skip-column-names',
            '--execute', $sql,
            $this->connection['database'],
        ], $this->environment());
    }

    /**
     * N2: SHOW FULL TABLES, because DROP TABLE does not touch views.
     *
     * @return array{0: list<string>, 1: list<string>} [tables, views]
     */
    public function tablesAndViews(): array
    {
        $tables = [];
        $views = [];

        foreach ($this->rows('SHOW FULL TABLES', 'existing tables') as $row) {
            if (strtoupper($row[1] ?? '') === 'VIEW') {
                $views[] = $row[0];
            } else {
                $tables[] = $row[0];
            }
        }

        return [$tables, $views];
    }

    public function inventory(): SchemaInventory
    {
        $rows = $this->rows(<<<'SQL'
            SET time_zone = '+00:00';
            SELECT 'SERVER', HEX(CURRENT_USER()), UTC_TIMESTAMP(), @@log_bin AND NOT @@log_bin_trust_function_creators, VERSION();
            SELECT 'ROUTINE', ROUTINE_TYPE, HEX(ROUTINE_NAME), CREATED, LAST_ALTERED, HEX(DEFINER), ROUTINE_DEFINITION IS NOT NULL,
                    SHA2(CONCAT_WS('|', HEX(ROUTINE_DEFINITION), HEX(DEFINER), HEX(IFNULL(DTD_IDENTIFIER, '')), IS_DETERMINISTIC, SQL_DATA_ACCESS,
                        SECURITY_TYPE, SQL_MODE, HEX(ROUTINE_COMMENT), CHARACTER_SET_CLIENT, COLLATION_CONNECTION, DATABASE_COLLATION), 256)
                FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA = DATABASE();
            SELECT 'PARAMETER', ROUTINE_TYPE, HEX(SPECIFIC_NAME), SHA2(CONCAT_WS('|', ORDINAL_POSITION, IFNULL(PARAMETER_MODE, ''),
                    HEX(IFNULL(PARAMETER_NAME, '')), HEX(DTD_IDENTIFIER), IFNULL(CHARACTER_SET_NAME, ''), IFNULL(COLLATION_NAME, '')), 256)
                FROM information_schema.PARAMETERS WHERE SPECIFIC_SCHEMA = DATABASE() ORDER BY SPECIFIC_NAME, ROUTINE_TYPE, ORDINAL_POSITION;
            SELECT 'EVENT', '', HEX(EVENT_NAME), CREATED, LAST_ALTERED, HEX(DEFINER), 1
                FROM information_schema.EVENTS WHERE EVENT_SCHEMA = DATABASE();
            SELECT 'VIEW', '', HEX(TABLE_NAME), '', '', HEX(DEFINER), 1
                FROM information_schema.VIEWS WHERE TABLE_SCHEMA = DATABASE();
            SELECT 'TRIGGER', '', HEX(TRIGGER_NAME), IFNULL(CREATED, ''), '', HEX(DEFINER), 1
                FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = DATABASE();
            SQL, 'existing stored routines and events');

        $server = array_shift($rows);

        if (($server[0] ?? null) !== 'SERVER' || count($server) !== 5) {
            throw new RuntimeException('could not enumerate existing stored routines and events (unexpected client output)');
        }

        $parameters = [];

        foreach ($rows as $index => $row) {
            if ($row[0] === 'PARAMETER') {
                $parameters["{$row[1]} {$row[2]}"][] = $row[3];
                unset($rows[$index]);
            }
        }

        return new SchemaInventory(
            user: (string) hex2bin($server[1]),
            takenAt: $server[2],
            binlogRestrictsCreators: $server[3] === '1',
            protectsSystemUsers: ! str_contains($server[4], 'MariaDB') && version_compare($server[4], '8.0.16', '>='),
            isMariaDb: str_contains($server[4], 'MariaDB'),
            objects: array_map(fn (array $row) => [
                'kind' => $row[0],
                'type' => strtoupper($row[1]),
                'name' => (string) hex2bin($row[2]),
                'created' => $row[3],
                'altered' => $row[4],
                'definer' => (string) hex2bin($row[5]),
                'readable' => $row[6] === '1',
                // The client prints NULL for a routine whose body is hidden.
                'fingerprint' => preg_match('/^[0-9a-f]{64}$/', $row[7] ?? '') && $row[6] === '1'
                    ? hash('sha256', implode('|', [$row[7], ...($parameters["{$row[1]} {$row[2]}"] ?? [])]))
                    : '',
            ], array_values($rows)),
        );
    }

    public function grants(): DatabaseGrants
    {
        return new DatabaseGrants(
            array_column($this->rows(
                // Identifiers in backticks, whatever the server's defaults (ANSI_QUOTES) are.
                "SET sql_mode = '', sql_quote_show_create = 1; SHOW GRANTS",
                'the privileges of the database account',
            ), 0),
            $this->connection['database'],
        );
    }

    public static function quoteIdentifier(string $name): string
    {
        return '`'.str_replace('`', '``', $name).'`';
    }

    /**
     * N4: keeps the exit code and the client's own message. Falling back to
     * stdout is safe ONLY because every statement run through this class
     * returns schema metadata; never use this for a dump or an import.
     */
    public static function describeFailure(ProcessRunResult $result): string
    {
        $detail = trim($result->errorOutput) !== '' ? trim($result->errorOutput) : trim($result->output);

        return 'exit code '.$result->exitCode.($detail !== '' ? ": {$detail}" : '');
    }

    /** @return list<list<string>> */
    private function rows(string $sql, string $what): array
    {
        $result = $this->execute($sql);

        if (! $result->successful()) {
            throw new RuntimeException("could not enumerate {$what} (".self::describeFailure($result).')');
        }

        $rows = [];

        foreach (explode("\n", $result->output) as $line) {
            if (trim($line) !== '') {
                // --batch escapes these four inside values.
                $rows[] = array_map(
                    fn (string $value) => strtr($value, ['\\\\' => '\\', '\\n' => "\n", '\\t' => "\t", '\\0' => "\0"]),
                    explode("\t", $line),
                );
            }
        }

        return $rows;
    }
}
