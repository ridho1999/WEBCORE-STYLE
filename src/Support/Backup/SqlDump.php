<?php

namespace CoreBank\Master\Support\Backup;

/**
 * What counts as a usable dump. Backup and restore share it, so backup can
 * never keep a file that restore would later refuse.
 */
final class SqlDump
{
    /** How much of the end of a dump is enough to find the marker in. */
    public const TAIL_BYTES = 1024;

    /**
     * mysqldump writes "-- Dump completed" as its very last line, and only
     * once everything before it was written; a truncated dump lacks it.
     */
    public static function isComplete(string $tail): bool
    {
        return preg_match('/(^|\n)-- Dump completed( on [^\n]*)?\s*$/D', $tail) === 1;
    }

    /**
     * Real mysqldump output starts with a header comment; anything that at
     * least begins like SQL is accepted, while a tar header or arbitrary text
     * is not.
     */
    public static function looksLikeSql(string $head): bool
    {
        return str_contains($head, '-- MySQL dump')
            || str_contains($head, '-- MariaDB dump')
            || preg_match('/^\s*(--|\/\*|CREATE\s|INSERT\s|DROP\s|LOCK\s|UNLOCK\s|SET\s)/i', $head) === 1;
    }
}
