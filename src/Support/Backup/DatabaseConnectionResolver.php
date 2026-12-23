<?php

namespace CoreBank\Master\Support\Backup;

use Illuminate\Support\Arr;
use Illuminate\Support\ConfigurationUrlParser;
use RuntimeException;

/**
 * The ONE place that turns a Laravel connection name into the host/database it
 * actually points at. The patch-apply connection guard, backup, and restore
 * all go through here, so none of them can validate or act on a different
 * database than the one `migrate` connects to.
 *
 * Mirrors Laravel's own resolution: the `url` key overrides the discrete
 * fields (DatabaseManager::configuration()), and a read/write split writes to
 * the `write` entry (ConnectionFactory::getWriteConfig()).
 */
final class DatabaseConnectionResolver
{
    /**
     * @return array|null the effective configuration, or null when no such
     *                    connection is configured
     *
     * @throws RuntimeException when Laravel would pick one of several hosts at
     *                          random, so there is no single effective target
     */
    public static function resolve(string $name): ?array
    {
        $config = Arr::get(config('database.connections'), $name);

        if ($config === null) {
            return null;
        }

        $config = (new ConfigurationUrlParser())->parseConfiguration($config);

        if (isset($config['read'])) {
            $write = $config['write'] ?? [];

            if (isset($write[0])) {
                $write = self::only($write, $name);
            }

            $config = Arr::except(array_merge($config, $write), ['read', 'write']);
        }

        if (is_array($config['host'] ?? null)) {
            $config['host'] = $config['host'] === [] ? null : self::only($config['host'], $name);
        }

        return $config;
    }

    /**
     * The connection backup and restore act on. Fails loudly instead of
     * letting a client fall back to root@127.0.0.1 with no database name —
     * that would "succeed" against the wrong (or no) database.
     */
    public static function tenant(): array
    {
        $connection = self::resolve('tenant');

        if ($connection === null || empty($connection['database'])) {
            throw new RuntimeException('the tenant database connection is not configured');
        }

        return $connection;
    }

    /**
     * Combines every field that determines which physical database a client
     * reaches: unix_socket or host + port (3306 when unset, so an implicit and
     * an explicit default port compare equal), and the database name. A socket
     * and a host are never assumed to be the same server. Returns null when
     * there is not enough information to identify a target (e.g. sqlite).
     */
    public static function identity(?array $resolved): ?string
    {
        if (empty($resolved['database'])) {
            return null;
        }

        if (! empty($resolved['unix_socket'])) {
            return implode('|', ['socket:'.$resolved['unix_socket'], $resolved['database']]);
        }

        if (empty($resolved['host'])) {
            return null;
        }

        return implode('|', [$resolved['host'], (string) ($resolved['port'] ?? 3306), $resolved['database']]);
    }

    private static function only(array $candidates, string $name): mixed
    {
        $candidates = array_values(array_unique($candidates, SORT_REGULAR));

        if (count($candidates) > 1) {
            throw new RuntimeException(
                "the '{$name}' database connection lists more than one write host, so backup, restore and migrate cannot be guaranteed to use the same one"
            );
        }

        return $candidates[0];
    }
}
