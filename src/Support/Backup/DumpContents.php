<?php

namespace CoreBank\Master\Support\Backup;

/**
 * What importing a dump is going to create, read from the dump itself, so an
 * older dump is judged exactly like a new one.
 *
 * Built from the output of `grep PATTERN`: the lines where mysqldump starts a
 * trigger, view, event, routine or foreign key. Row data cannot match, because
 * mysqldump escapes the newline that would have to precede it. The body of a
 * routine could, which at worst asks for a privilege too many.
 */
final class DumpContents
{
    public const PATTERN = '^/\*!50003 CREATE\*/'
        .'|^/\*!50013 DEFINER='
        .'|^/\*!50106 CREATE\*/'
        .'|^CREATE (OR REPLACE )?(DEFINER=.* )?(AGGREGATE )?(PROCEDURE|FUNCTION|PACKAGE) '
        .'|^ *CONSTRAINT .* FOREIGN KEY '
        .'|^SET @@(GLOBAL\.GTID_PURGED|SESSION\.SQL_LOG_BIN)';

    /** Lines of context: MariaDB keeps line breaks between TRIGGER and its name. */
    public const CONTEXT_LINES = 3;

    private const IDENTIFIER = '(?:`(?:[^`]|``)+`|"(?:[^"]|"")+"|[^\s`".]+)';

    /** @var array<string, true> 'user@host' of every DEFINER */
    private array $definers = [];

    /** @var array<string, true> any of VIEW, TRIGGER, EVENT, ROUTINE, FUNCTION, FOREIGN KEY, FOREIGN KEY ELSEWHERE, GTID */
    private array $kinds = [];

    /** @var list<string> */
    private array $triggers = [];

    public function __construct(string $matches)
    {
        // Double quotes for objects created in ANSI_QUOTES or Oracle mode.
        $quoted = '(?:`(?:[^`]|``)*`|"(?:[^"]|"")*")';

        foreach (preg_split('/\n/', $matches) as $line) {
            $kind = match (true) {
                (bool) preg_match("~^/\*!50003 CREATE\*/\s*(?:/\*!\d+ DEFINER=.*?\*/)?\s*/\*!50003\s+(\w+)~i", $line, $match) => strtoupper($match[1]),
                str_starts_with($line, '/*!50013 DEFINER=') => 'VIEW',
                str_starts_with($line, '/*!50106 CREATE*/') => 'EVENT',
                (bool) preg_match("~^CREATE (?:OR REPLACE )?(?:DEFINER=\S.*? )?(?:AGGREGATE )?(PROCEDURE|FUNCTION|PACKAGE) ~", $line, $match) => $match[1],
                (bool) preg_match('~^ *CONSTRAINT .* FOREIGN KEY .* REFERENCES '.$quoted.'(\.)?~', $line, $match) => isset($match[1]) ? 'FOREIGN KEY ELSEWHERE' : 'FOREIGN KEY',
                str_starts_with($line, 'SET @@') => 'GTID',
                default => null,
            };

            if ($kind === null) {
                continue;
            }

            $this->kinds[$kind] = true;

            if (in_array($kind, ['PROCEDURE', 'FUNCTION', 'PACKAGE'], true)) {
                $this->kinds['ROUTINE'] = true;
            }

            if (preg_match("~DEFINER=({$quoted})(?:@({$quoted}))?~", $line, $match)) {
                $this->definers[$this->unquote($match[1]).'@'.$this->unquote($match[2] ?? '``')] = true;
            }
        }

        $identifier = self::IDENTIFIER;
        preg_match_all("~/\*!50003\s+TRIGGER\s+(?:IF\s+NOT\s+EXISTS\s+)?(?:{$identifier}\s*\.\s*)?({$identifier})~i", $matches, $names);
        $this->triggers = array_map($this->unquote(...), $names[1]);
    }

    public function has(string $kind): bool
    {
        return isset($this->kinds[$kind]);
    }

    /** @return list<string> definers other than $user, as 'user@host' */
    public function foreignDefiners(string $user): array
    {
        return array_values(array_diff(array_keys($this->definers), [$user]));
    }

    public function hasTrigger(string $name): bool
    {
        return in_array(mb_strtolower($name), array_map(mb_strtolower(...), $this->triggers), true);
    }

    private function unquote(string $identifier): string
    {
        $quote = $identifier[0];

        return in_array($quote, ['`', '"'], true)
            ? str_replace($quote.$quote, $quote, substr($identifier, 1, -1))
            : $identifier;
    }
}
