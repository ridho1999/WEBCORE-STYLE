<?php

namespace CoreBank\Master\Support\Backup;

/**
 * What an account may do in one database, read from SHOW GRANTS.
 *
 * Deliberately three-valued: grants held through a MySQL role, on single
 * tables, or cut down by a partial REVOKE cannot be judged from this text, and
 * callers must not mistake "can't tell" for either yes or no.
 */
final class DatabaseGrants
{
    /** Any one of these allows creating an object owned by another DEFINER. */
    private const DEFINER_PRIVILEGES = ['SUPER', 'SET USER', 'SET_USER_ID', 'SET_ANY_DEFINER'];

    /** @var array<string, true> */
    private array $global = [];

    /** @var array<string, true> */
    private array $database = [];

    /** @var array<string, true> MySQL partial revokes: granted globally, taken away for one database */
    private array $revoked = [];

    private bool $inconclusive = false;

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
            } elseif (preg_match('/^GRANT (.+?) ON `((?:[^`]|``)+)`\.\* TO /', $line, $match)) {
                if ($this->patternMatches(str_replace('``', '`', $match[2]), $database)) {
                    $this->database += array_fill_keys(preg_split('/,\s*/', $match[1]), true);
                }
            } else {
                if (preg_match('/^REVOKE (.+?) ON /', $line, $match)) {
                    $this->revoked += array_fill_keys(preg_split('/,\s*/', $match[1]), true);
                }

                $this->inconclusive = true;
            }
        }
    }

    /** True: granted. False: definitely not granted. Null: cannot tell. */
    public function allows(string $privilege): ?bool
    {
        if (isset($this->revoked[$privilege])) {
            return null;
        }

        $granted = isset($this->global['ALL PRIVILEGES']) || isset($this->global[$privilege])
            || isset($this->database['ALL PRIVILEGES']) || isset($this->database[$privilege]);

        return $granted ?: ($this->inconclusive ? null : false);
    }

    /** For privileges that only exist at the global level. */
    public function allowsGlobally(string ...$anyOf): ?bool
    {
        foreach (['ALL PRIVILEGES', ...$anyOf] as $privilege) {
            if (isset($this->global[$privilege])) {
                return true;
            }
        }

        return $this->inconclusive ? null : false;
    }

    /**
     * Whether an object owned by another DEFINER can be created.
     *
     * @param  bool  $protectsSystemUsers  on such a server, a DEFINER that holds SYSTEM_USER (root does)
     *                                     additionally requires SYSTEM_USER. Which accounts hold it is not
     *                                     visible to an ordinary one, so it is always asked for.
     */
    public function allowsForeignDefiner(bool $protectsSystemUsers): ?bool
    {
        $allowed = $this->allowsGlobally(...self::DEFINER_PRIVILEGES);

        return $allowed && $protectsSystemUsers ? $this->allowsGlobally('SYSTEM_USER') : $allowed;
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
