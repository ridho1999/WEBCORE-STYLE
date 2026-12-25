#!/usr/bin/env php
<?php

/**
 * Maintainer tool: regenerate CHANGELOG.md from this repo's own git tags,
 * run by hand right before (or right after) cutting a release tag. Not a
 * package feature — never registered on MasterServiceProvider, never runs
 * on a bank's installation.
 *
 * Usage (from the repo root): php bin/generate-changelog.php
 */

require __DIR__.'/../vendor/autoload.php';

use CoreBank\Master\Support\ChangelogGenerator;

function run(string $command): string
{
    $output = shell_exec($command);

    if ($output === null || $output === false) {
        fwrite(STDERR, "Command failed: {$command}\n");
        exit(1);
    }

    return $output;
}

$repoRoot = dirname(__DIR__);
chdir($repoRoot);

$tagLines = array_filter(explode("\n", run(
    "git for-each-ref refs/tags --sort=creatordate --format='%(refname:short)|%(creatordate:short)|%(contents:subject)'"
)));

$releases = [];
foreach ($tagLines as $line) {
    [$tag, $date, $subject] = explode('|', $line, 3);
    $body = trim(run('git tag -l --format=\'%(contents:body)\' '.escapeshellarg($tag)));
    $releases[] = ['tag' => $tag, 'date' => $date, 'subject' => $subject, 'body' => $body];
}

$latestTag = $releases === [] ? null : end($releases)['tag'];
$unreleasedRange = $latestTag === null ? 'HEAD' : "{$latestTag}..HEAD";
$unreleasedLog = trim(run("git log {$unreleasedRange} --no-merges --pretty=format:%s"));
$unreleasedSubjects = $unreleasedLog === '' ? [] : explode("\n", $unreleasedLog);

$changelog = (new ChangelogGenerator())->generate($releases, $unreleasedSubjects);

file_put_contents($repoRoot.'/CHANGELOG.md', $changelog);

fwrite(STDOUT, 'CHANGELOG.md written: '.count($releases)." release(s), ".count($unreleasedSubjects)." unreleased commit(s).\n");
