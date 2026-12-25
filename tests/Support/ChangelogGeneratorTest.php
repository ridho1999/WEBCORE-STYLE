<?php

namespace CoreBank\Master\Tests\Support;

use CoreBank\Master\Support\ChangelogGenerator;
use PHPUnit\Framework\TestCase;

/**
 * ChangelogGenerator is a maintainer tool (bin/generate-changelog.php), not a
 * package feature shipped to banks — it is never registered on
 * MasterServiceProvider. Its formatting logic is covered here with plain
 * data (no real git repo involved); the CLI script is a thin wrapper that
 * shells out to git for that data and is not itself unit-tested.
 */
class ChangelogGeneratorTest extends TestCase
{
    public function test_formats_releases_newest_first(): void
    {
        // Input is oldest-first (as `git for-each-ref --sort=creatordate`
        // naturally returns tags) — the generator is responsible for
        // reversing to newest-first display order.
        $markdown = (new ChangelogGenerator())->generate([
            ['tag' => 'v1.0.0', 'date' => '2026-12-22', 'subject' => 'first release', 'body' => ''],
            ['tag' => 'v1.1.0', 'date' => '2026-12-23', 'subject' => 'second release', 'body' => ''],
        ]);

        $this->assertLessThan(strpos($markdown, 'v1.0.0'), strpos($markdown, 'v1.1.0'));
    }

    public function test_includes_tag_date_subject_and_body(): void
    {
        $markdown = (new ChangelogGenerator())->generate([
            ['tag' => 'v1.3.0', 'date' => '2026-12-23', 'subject' => 'Patch & Deployment', 'body' => "Adds master:patch-check.\n\nCompanion to patch:create."],
        ]);

        $this->assertStringContainsString('## [v1.3.0] - 2026-12-23', $markdown);
        $this->assertStringContainsString('Patch & Deployment', $markdown);
        $this->assertStringContainsString('Adds master:patch-check.', $markdown);
        $this->assertStringContainsString('Companion to patch:create.', $markdown);
    }

    public function test_omits_body_paragraph_when_release_has_no_body(): void
    {
        $markdown = (new ChangelogGenerator())->generate([
            ['tag' => 'v1.0.0', 'date' => '2026-12-22', 'subject' => 'feat: add ModuleCatalog', 'body' => ''],
        ]);

        $this->assertStringContainsString('## [v1.0.0] - 2026-12-22', $markdown);
        $this->assertStringContainsString('feat: add ModuleCatalog', $markdown);
        // No stray blank-body artifact: exactly one blank line between the
        // heading+subject block and whatever follows (end of string here).
        $this->assertMatchesRegularExpression('/feat: add ModuleCatalog\n$/', rtrim($markdown)."\n");
    }

    public function test_includes_unreleased_section_with_commit_list_when_given(): void
    {
        $markdown = (new ChangelogGenerator())->generate(
            releases: [['tag' => 'v1.0.0', 'date' => '2026-12-22', 'subject' => 'first', 'body' => '']],
            unreleasedSubjects: ['fix: handle null case', 'feat: add thing']
        );

        $this->assertStringContainsString('## [Unreleased]', $markdown);
        $this->assertStringContainsString('- fix: handle null case', $markdown);
        $this->assertStringContainsString('- feat: add thing', $markdown);
        $this->assertTrue(strpos($markdown, '[Unreleased]') < strpos($markdown, 'v1.0.0'));
    }

    public function test_omits_unreleased_section_when_no_unreleased_commits(): void
    {
        $markdown = (new ChangelogGenerator())->generate(
            releases: [['tag' => 'v1.0.0', 'date' => '2026-12-22', 'subject' => 'first', 'body' => '']],
            unreleasedSubjects: []
        );

        $this->assertStringNotContainsString('[Unreleased]', $markdown);
    }

    public function test_starts_with_a_changelog_heading(): void
    {
        $markdown = (new ChangelogGenerator())->generate([
            ['tag' => 'v1.0.0', 'date' => '2026-12-22', 'subject' => 'first', 'body' => ''],
        ]);

        $this->assertStringStartsWith("# Changelog\n", $markdown);
    }
}
