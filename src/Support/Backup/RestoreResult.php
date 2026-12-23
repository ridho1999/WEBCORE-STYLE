<?php

namespace CoreBank\Master\Support\Backup;

final class RestoreResult
{
    /**
     * @param  list<string>  $unrestored  things that differ from the state the dump was taken in and that
     *                                    the restore could not put back
     */
    public function __construct(public readonly array $unrestored = []) {}
}
