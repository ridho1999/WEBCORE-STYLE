<?php

namespace CoreBank\Master\Support\Backup;

final class RestoreResult
{
    /**
     * @param  list<string>  $unrestored  things that differ from the state the dump was taken in and that
     *                                    the restore could not put back
     * @param  list<string>  $recreatedRoutines  routines that are back as they were, but had to be dropped (by the
     *                                           import or before it), which deletes every privilege granted on them
     */
    public function __construct(public readonly array $unrestored = [], public readonly array $recreatedRoutines = []) {}

    public function describeLostGrants(): string
    {
        return 'these stored routines had to be recreated, and the server deletes EXECUTE privileges granted on a single routine when it is dropped. '
            .'Grant them again to any other account that needs them: '.implode(', ', $this->recreatedRoutines);
    }
}
