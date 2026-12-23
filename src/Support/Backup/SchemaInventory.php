<?php

namespace CoreBank\Master\Support\Backup;

/**
 * The routines, events, views and triggers one account could see in the
 * tenant database at one moment.
 *
 * DatabaseBackupService stores it as the first line of every dump (an SQL
 * comment, so the file stays importable by hand). That line is what lets
 * DatabaseRestoreService tell "existed when the dump was taken" apart from
 * "created since", and "the dump recreates this" apart from "nothing can
 * recreate this": a dump on its own does not say what it left out.
 */
final class SchemaInventory
{
    private const COMMENT_PREFIX = '-- master-backup-inventory-v1: ';

    /**
     * @param  string  $user  CURRENT_USER() of the inspecting account
     * @param  string  $takenAt  database server time, UTC
     * @param  bool  $binlogRestrictsCreators  the server only lets SUPER create functions/triggers
     * @param  bool  $protectsSystemUsers  the server has MySQL's SYSTEM_USER privilege (8.0.16+, never MariaDB)
     * @param  bool  $isMariaDb  the server is MariaDB rather than MySQL
     * @param  list<array{kind: string, type: string, name: string, created: string, altered: string, definer: string, readable: bool, fingerprint: string}>  $objects  fingerprint: a hash
     *         of a routine's full definition, '' when it could not be computed
     * @param  bool  $routinesCaptured  the dump this belongs to recreates its routines
     * @param  bool  $eventsCaptured  the dump this belongs to recreates its events
     */
    public function __construct(
        public readonly string $user,
        public readonly string $takenAt,
        public readonly bool $binlogRestrictsCreators,
        public readonly bool $protectsSystemUsers,
        public readonly bool $isMariaDb,
        public readonly array $objects,
        public readonly bool $routinesCaptured = false,
        public readonly bool $eventsCaptured = false,
    ) {}

    public function withCaptured(bool $routines, bool $events): self
    {
        return new self($this->user, $this->takenAt, $this->binlogRestrictsCreators, $this->protectsSystemUsers, $this->isMariaDb, $this->objects, $routines, $events);
    }

    /** @return array<string, array> objects of the given kinds, keyed by kind, type and name */
    public function objects(string ...$kinds): array
    {
        $found = [];

        foreach ($this->objects as $object) {
            if (in_array($object['kind'], $kinds, true)) {
                // Routine and event names are case-insensitive on the server.
                $found[mb_strtolower("{$object['kind']} {$object['type']} {$object['name']}")] = $object;
            }
        }

        return $found;
    }

    /**
     * A MariaDB package and its body are one unit: dropping the first drops
     * the second.
     *
     * @return array<string, array{objects: list<array>, fingerprint: string}> routines by unit
     */
    public function routineUnits(): array
    {
        $units = [];

        foreach ($this->objects('ROUTINE') as $object) {
            $type = $object['type'] === 'PACKAGE BODY' ? 'PACKAGE' : $object['type'];
            $units[mb_strtolower("{$type} {$object['name']}")][$object['type']] = $object;
        }

        return array_map(function (array $objects): array {
            ksort($objects);
            $fingerprints = array_column($objects, 'fingerprint');

            return [
                'objects' => array_values($objects),
                'fingerprint' => in_array('', $fingerprints, true) ? '' : implode('|', array_keys($objects)).':'.implode('|', $fingerprints),
            ];
        }, $units);
    }

    public function isCaptured(string $kind): bool
    {
        return $kind === 'EVENT' ? $this->eventsCaptured : $this->routinesCaptured;
    }

    /** Base64, so no object name can ever break out of the comment line. */
    public function toDumpComment(): string
    {
        return self::COMMENT_PREFIX.base64_encode(json_encode(get_object_vars($this), JSON_THROW_ON_ERROR))."\n";
    }

    /** Null for a dump that carries no (readable) inventory, e.g. one written by an older version. */
    public static function fromDumpFile(string $path): ?self
    {
        $handle = @gzopen($path, 'rb');

        if ($handle === false) {
            return null;
        }

        try {
            if (gzread($handle, strlen(self::COMMENT_PREFIX)) !== self::COMMENT_PREFIX) {
                return null;
            }

            $encoded = '';

            while (($chunk = gzgets($handle, 65536)) !== false) {
                $encoded .= $chunk;

                if (str_ends_with($chunk, "\n")) {
                    break;
                }
            }
        } finally {
            gzclose($handle);
        }

        $data = json_decode((string) base64_decode(trim($encoded), true), true);

        try {
            return is_array($data) ? new self(...$data) : null;
        } catch (\Error) {
            return null;
        }
    }
}
