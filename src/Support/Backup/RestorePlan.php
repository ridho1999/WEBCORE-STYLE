<?php

namespace CoreBank\Master\Support\Backup;

/** Everything a restore is going to do, decided before it changes anything. */
final class RestorePlan
{
    /**
     * @param  string  $file  absolute path of the validated dump
     * @param  list<string>  $tables
     * @param  list<string>  $views
     * @param  list<array>  $createdSinceDump  routines and events to remove (see SchemaInventory::$objects)
     * @param  string  $filter  sed script the dump passes through on its way to the server, '' for none
     */
    public function __construct(
        public readonly string $file,
        public readonly string $database,
        public readonly DatabaseClient $client,
        public readonly ?SchemaInventory $inventory,
        public readonly array $tables,
        public readonly array $views,
        public readonly array $createdSinceDump,
        public readonly string $filter,
        public readonly RestoreResult $result,
    ) {}
}
