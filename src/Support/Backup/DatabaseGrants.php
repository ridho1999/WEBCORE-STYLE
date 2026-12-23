<?php

namespace CoreBank\Master\Support\Backup;

/**
 * What an account may do in one database, read from SHOW GRANTS.
 *
 * Answers "certainly granted" or not. Rights held through a MySQL role, on
 * single tables, or cut down by a partial REVOKE cannot be confirmed from this
 * text and count as not granted: every caller asks before something it could
 * not undo.
 */
final class DatabaseGrants
{
    /** Any one of these allows creating an object owned by another DEFINER. */
    private const DEFINER_PRIVILEGES = ['SUPER', 'SET USER', 'SET_USER_ID', 'SET_ANY_DEFINER'];

    /** @var array<string, true> */
    private array $global = [];

    /** @var array<string, array<string, true>> by grantee: the account itself, or a role MariaDB expands */
    private array $database = [];

    /** @var array<string, true> MySQL partial revokes: granted globally, taken away for one database */
    private array $revoked = [];

    /** @param  list<string>  $lines  one SHOW GRANTS row each, unescaped */
    public function __construct(array $lines, string $database)
    {
        foreach ($lines as $line) {
            if (preg_match('/^GRANT PROXY |^SET DEFAULT ROLE /', $line)) {
                continue;
            }

            // Rights on one routine say nothing about routines in general.
            if (preg_match('/^GRANT .+ ON (PROCEDURE|FUNCTION|PACKAGE) /', $line)) {
                continue;
            }

            if (preg_match('/^GRANT (.+?) ON \*\.\* TO /', $line, $match)) {
                $this->global += array_fill_keys(preg_split('/,\s*/', $match[1]), true);
            } elseif (preg_match('/^GRANT (.+?) ON `((?:[^`]|``)+)`\.\* TO (`(?:[^`]|``)*`(?:@`(?:[^`]|``)*`)?)/', $line, $match)) {
                if ($this->patternMatches(str_replace('``', '`', $match[2]), $database)) {
                    $this->addDatabaseGrant($match[3], array_fill_keys(preg_split('/,\s*/', $match[1]), true));
                }
            } elseif (preg_match('/^REVOKE (.+?) ON `((?:[^`]|``)+)`\.\* FROM /', $line, $match)) {
                if ($this->patternMatches(str_replace('``', '`', $match[2]), $database)) {
                    $this->revoked += array_fill_keys(preg_split('/,\s*/', $match[1]), true);
                }
            }
        }
    }

    /**
     * When several patterns match a database, the server applies only the most
     * specific one. Rather than re-implement its ordering, a privilege counts
     * only if every matching grant of that grantee includes it.
     */
    private function addDatabaseGrant(string $grantee, array $privileges): void
    {
        $known = $this->database[$grantee] ?? null;

        $this->database[$grantee] = match (true) {
            $known === null, isset($known['ALL PRIVILEGES']) => $privileges,
            isset($privileges['ALL PRIVILEGES']) => $known,
            default => array_intersect_key($known, $privileges),
        };
    }

    public function allows(string $privilege): bool
    {
        if (isset($this->revoked[$privilege])) {
            return false;
        }

        foreach ([$this->global, ...array_values($this->database)] as $privileges) {
            if (isset($privileges['ALL PRIVILEGES']) || isset($privileges[$privilege])) {
                return true;
            }
        }

        return false;
    }

    /** For privileges that only exist at the global level. */
    public function allowsGlobally(string ...$anyOf): bool
    {
        foreach (['ALL PRIVILEGES', ...$anyOf] as $privilege) {
            if (isset($this->global[$privilege])) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether an object owned by another DEFINER can be created.
     *
     * @param  bool  $protectsSystemUsers  on such a server, a DEFINER that holds SYSTEM_USER (root does)
     *                                     additionally requires SYSTEM_USER. Which accounts hold it is not
     *                                     visible to an ordinary one, so it is always asked for.
     */
    public function allowsForeignDefiner(bool $protectsSystemUsers): bool
    {
        return $this->allowsGlobally(...self::DEFINER_PRIVILEGES)
            && (! $protectsSystemUsers || $this->allowsGlobally('SYSTEM_USER'));
    }

    /** Database-level grants use LIKE wildcards: `bank\_%`. */
    private function patternMatches(string $pattern, string $database): bool
    {
        $regex = '';

        for ($i = 0, $length = strlen($pattern); $i < $length; $i++) {
            $regex .= match (true) {
                $pattern[$i] === '\\' && $i + 1 < $length => preg_quote($pattern[++$i], '/'),
                $pattern[$i] === '%' => '.*',
                $pattern[$i] === '_' => '.',
                default => preg_quote($pattern[$i], '/'),
            };
        }

        return preg_match('/^'.$regex.'$/is', $database) === 1;
    }
}
