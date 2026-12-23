<?php

namespace CoreBank\Master\Console\Commands;

use Composer\InstalledVersions;
use CoreBank\Master\Support\Patch\PatchInspector;
use Illuminate\Console\Command;

class PatchCheck extends Command
{
    protected $signature = 'master:patch-check {path}';

    protected $description = 'Inspect a patch zip and report whether it is safe to apply, without writing anything';

    public function handle(PatchInspector $inspector): int
    {
        $report = $inspector->inspect($this->argument('path'));
        $manifest = $report->manifest;

        $installedVersion = ltrim(InstalledVersions::getPrettyVersion('core-bank/master') ?? '', 'vV');

        $this->line("From version: {$manifest->fromVersion}");
        $this->line("To version: {$manifest->toVersion}");
        $this->line("Installed version: {$installedVersion}");

        if ($report->versionMatches) {
            $this->info('Version check: installed version matches manifest from_version.');
        } else {
            $this->error('Version check: installed version does NOT match manifest from_version.');
        }

        foreach ($report->driftWarnings as $warning) {
            $this->warn($warning);
        }

        foreach ($report->forbiddenFiles as $forbiddenFile) {
            $this->error("Forbidden file in patch payload: {$forbiddenFile}");
        }

        foreach ($manifest->newMigrations as $migration) {
            $this->line("would run: {$migration}");
        }

        return $report->safeToApply ? self::SUCCESS : self::FAILURE;
    }
}
