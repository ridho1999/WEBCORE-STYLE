<?php

namespace CoreBank\Master\Support;

/**
 * Pure formatting for CHANGELOG.md, used by bin/generate-changelog.php (a
 * maintainer tool run at release time — never registered as a package
 * command, since it has nothing to do with a bank's own installation).
 *
 * Takes already-extracted git-tag data rather than shelling out itself, so
 * the formatting is unit-testable without a real git repository.
 */
final class ChangelogGenerator
{
    /**
     * @param  list<array{tag: string, date: string, subject: string, body: string}>  $releases  oldest first
     * @param  list<string>  $unreleasedSubjects  commit subjects since the latest tag, in any order
     */
    public function generate(array $releases, array $unreleasedSubjects = []): string
    {
        $sections = ["# Changelog\n"];

        if ($unreleasedSubjects !== []) {
            $lines = array_map(static fn (string $subject): string => "- {$subject}", $unreleasedSubjects);
            $sections[] = "## [Unreleased]\n\n".implode("\n", $lines)."\n";
        }

        foreach (array_reverse($releases) as $release) {
            $sections[] = $this->formatRelease($release);
        }

        return implode("\n", $sections);
    }

    /**
     * @param  array{tag: string, date: string, subject: string, body: string}  $release
     */
    private function formatRelease(array $release): string
    {
        $section = "## [{$release['tag']}] - {$release['date']}\n\n{$release['subject']}\n";

        if (trim($release['body']) !== '') {
            $section .= "\n".rtrim($release['body'])."\n";
        }

        return $section;
    }
}
