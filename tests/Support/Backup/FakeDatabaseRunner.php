<?php

namespace CoreBank\Master\Tests\Support\Backup;

use Closure;
use CoreBank\Master\Support\Backup\ProcessRunnerContract;
use CoreBank\Master\Support\Backup\ProcessRunResult;
use CoreBank\Master\Support\Backup\SymfonyProcessRunner;

/**
 * Stands in for the database clients, answering by what a command DOES rather
 * than by its position in a sequence. Anything that is not a database command
 * (patch-apply's `tar`) really runs unless a test overrides it.
 *
 * Fakes prove orchestration only; what a real server accepts is covered by
 * RealDatabaseRollbackTest.
 */
final class FakeDatabaseRunner implements ProcessRunnerContract
{
    public const DUMP = "-- MySQL dump 10.19\nCREATE TABLE demo (id INT);\n-- Dump completed on 2026-12-23 00:00:00\n";

    /** @var list<array{kind: string, command: array, env: array}> */
    public array $calls = [];

    /** @param  array<string, ProcessRunResult|Closure>  $answers  by kind, see kindOf() */
    public function __construct(private array $answers = []) {}

    public static function ok(string $output = ''): ProcessRunResult
    {
        return new ProcessRunResult(0, $output);
    }

    public static function failure(string $error = '', string $output = ''): ProcessRunResult
    {
        return new ProcessRunResult(1, $output, $error);
    }

    /** Client output for the inventory query; rows are [kind, type, name, created, altered, definer, readable, body = '']. */
    public static function inventory(array $rows = [], string $user = 'root@localhost', string $takenAt = '2026-12-23 00:00:00'): ProcessRunResult
    {
        $lines = [implode("\t", ['SERVER', bin2hex($user), $takenAt, '0', '10.11.14-MariaDB'])];

        foreach ($rows as $row) {
            [$kind, $type, $name, $created, $altered, $definer, $readable] = $row;
            $lines[] = implode("\t", [$kind, $type, bin2hex($name), $created, $altered, bin2hex($definer), $readable ? '1' : '0', hash('sha256', $row[7] ?? '')]);
        }

        return self::ok(implode("\n", $lines)."\n");
    }

    public function run(array $command, array $env = []): ProcessRunResult
    {
        $kind = $this->kindOf($command);
        $this->calls[] = ['kind' => $kind, 'command' => $command, 'env' => $env];

        $answer = $this->answers[$kind] ?? match ($kind) {
            'dump' => self::ok(self::DUMP),
            'head', 'tail' => self::ok(self::DUMP),
            'inventory' => self::inventory(),
            'grants' => self::ok("GRANT ALL PRIVILEGES ON *.* TO `root`@`localhost`\n"),
            'tar-create', 'tar-extract', 'other' => (new SymfonyProcessRunner())->run($command, $env),
            default => self::ok(),
        };

        return $answer instanceof Closure ? $answer($command, $env) : $answer;
    }

    /** @return list<string> */
    public function kinds(): array
    {
        return array_column($this->calls, 'kind');
    }

    /** The only call of this kind. */
    public function call(string $kind): array
    {
        $calls = array_values(array_filter($this->calls, fn (array $call) => $call['kind'] === $kind));

        if (count($calls) !== 1) {
            throw new \LogicException(count($calls)." calls of kind '{$kind}', expected exactly one");
        }

        return $calls[0];
    }

    /** The SQL passed to the only `mysql --execute` call of this kind. */
    public function sql(string $kind): string
    {
        $command = $this->call($kind)['command'];

        return $command[array_search('--execute', $command, true) + 1];
    }

    private function kindOf(array $command): string
    {
        $sql = ($at = array_search('--execute', $command, true)) === false ? '' : $command[$at + 1];

        return match (true) {
            $command[0] === 'mysqldump' => 'dump',
            $command[0] === 'gunzip' => 'integrity',
            $command[0] === 'bash' && str_contains($command[2], 'head -c') => 'head',
            $command[0] === 'bash' && str_contains($command[2], 'tail -c') => 'tail',
            $command[0] === 'bash' && str_contains($command[2], 'grep') => 'contents',
            $command[0] === 'bash' && str_contains($command[2], 'mysql') => 'import',
            $command[0] === 'mysql' && $sql === 'SHOW FULL TABLES' => 'tables',
            $command[0] === 'mysql' && str_ends_with($sql, 'SHOW GRANTS') => 'grants',
            $command[0] === 'mysql' && $sql === 'SHOW EVENTS' => 'events',
            $command[0] === 'mysql' && str_contains($sql, 'information_schema.ROUTINES') => 'inventory',
            $command[0] === 'mysql' && (str_contains($sql, 'DROP TABLE') || str_contains($sql, 'DROP VIEW')) => 'drop-tables',
            $command[0] === 'mysql' && str_contains($sql, 'DROP ') => 'drop-programs',
            $command[0] === 'tar' && $command[1] === '-czf' => 'tar-create',
            $command[0] === 'tar' && $command[1] === '-xzf' => 'tar-extract',
            default => 'other',
        };
    }
}
