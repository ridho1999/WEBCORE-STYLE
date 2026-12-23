<?php

namespace CoreBank\Master\Console\Commands;

use CoreBank\Master\Console\Concerns\WritesUntrustedOutput;
use CoreBank\Master\Support\Patch\InstalledMasterVersion;
use CoreBank\Master\Support\Patch\PatchInspector;
use Illuminate\Console\Command;

class PatchCheck extends Command
{
    use WritesUntrustedOutput;

    protected $signature = 'master:patch-check {path}';

    protected $description = 'Inspect a patch zip and report whether it is safe to apply, without writing anything';

    public function handle(PatchInspector $inspector): int
    {
        $report = $inspector->inspect($this->argument('path'));
        $manifest = $report->manifest;

        $installedVersion = InstalledMasterVersion::current();

        $this->safeOutput('line', "From version: {$manifest->fromVersion}");
        $this->safeOutput('line', "To version: {$manifest->toVersion}");
        $this->safeOutput('line', "Installed version: {$installedVersion}");

        if ($report->versionMatches) {
            $this->info('Version check: installed version matches manifest from_version.');
        } else {
            $this->error('Version check: installed version does NOT match manifest from_version.');
        }

        foreach ($report->driftWarnings as $warning) {
            $this->safeOutput('warn', $warning);
        }

        foreach ($report->forbiddenFiles as $forbiddenFile) {
            $this->safeOutput('error', "Forbidden file in patch payload: {$forbiddenFile}");
        }

        foreach ($manifest->newMigrations as $migration) {
            $this->safeOutput('line', "would run: {$migration}");
        }

        return $report->safeToApply ? self::SUCCESS : self::FAILURE;
    }
}
