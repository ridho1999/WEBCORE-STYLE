<?php

namespace CoreBank\Master\Support\Backup;

interface ProcessRunnerContract
{
    public function run(array $command, array $env = []): ProcessRunResult;
}
