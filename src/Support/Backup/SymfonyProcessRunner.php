<?php

namespace CoreBank\Master\Support\Backup;

use Symfony\Component\Process\Process;

class SymfonyProcessRunner implements ProcessRunnerContract
{
    public function run(array $command, array $env = []): ProcessRunResult
    {
        // Timeout null: a mysqldump of a large tenant database can legitimately
        // run far longer than Symfony Process's 60s default; nothing in the brief
        // asks for an arbitrary ceiling, so this process never self-times-out.
        $process = new Process($command, null, null, null, null);

        // setEnv() only stores $env; Process::start() merges it with the current
        // process's inherited environment at run time (defaults fill in anything
        // not explicitly set), so no manual getenv()/array_merge() is needed here.
        $process->setEnv($env);

        $process->run();

        return new ProcessRunResult((int) $process->getExitCode(), $process->getOutput(), $process->getErrorOutput());
    }
}
