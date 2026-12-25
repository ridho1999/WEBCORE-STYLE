<?php

namespace CoreBank\Master\Support;

/**
 * Pure planning for the "bump master to X.Y.Z" pull request pipeline, used
 * by bin/bump-bank-repos.php (a maintainer tool run at release time, never
 * registered as a package command — it never runs on a bank's own
 * installation, only in THIS repo's own release pipeline).
 *
 * Takes an already-fetched bank-repo list (from Portal's
 * GET /api/internal/bank-repos, see portal-provisioning's
 * BankRepoListController) rather than calling Portal itself, so the
 * decision of which banks need a bump — and the exact PR title/branch name —
 * is unit-testable without any network access or real GitHub repository.
 *
 * Deliberately conservative: a bank whose master_version cannot be compared
 * (null, or already equal to the new version) is left out of the plan
 * rather than guessed at, since opening a redundant or wrong PR against an
 * external team's repo is worse than requiring a manual follow-up.
 */
final class BankRepoBumpPlanner
{
    public const PR_TITLE_PREFIX = 'bump master to';

    /**
     * @param  list<array{code: string, repo_url: string, master_version: ?string}>  $bankRepos
     * @return list<array{code: string, repo_url: string, branch: string, pr_title: string, pr_body: string}>
     */
    public function plan(array $bankRepos, string $newVersion): array
    {
        $plan = [];

        foreach ($bankRepos as $bank) {
            if (! $this->needsBump($bank['master_version'] ?? null, $newVersion)) {
                continue;
            }

            $plan[] = [
                'code' => $bank['code'],
                'repo_url' => $bank['repo_url'],
                'branch' => $this->branchName($newVersion),
                'pr_title' => $this->prTitle($newVersion),
                'pr_body' => $this->prBody($bank['code'], $bank['master_version'] ?? null, $newVersion),
            ];
        }

        return $plan;
    }

    private function needsBump(?string $currentVersion, string $newVersion): bool
    {
        if ($currentVersion === null || $currentVersion === '') {
            // Belum pernah lapor versi sama sekali — tidak cukup informasi
            // untuk tahu apakah bank ini sudah di versi baru atau belum;
            // biarkan operator yang menangani manual, daripada menebak.
            return false;
        }

        return ltrim($currentVersion, 'v') !== ltrim($newVersion, 'v');
    }

    private function branchName(string $newVersion): string
    {
        return 'bump-master-'.ltrim($newVersion, 'v');
    }

    public function prTitle(string $newVersion): string
    {
        return self::PR_TITLE_PREFIX.' '.ltrim($newVersion, 'v');
    }

    private function prBody(string $code, ?string $currentVersion, string $newVersion): string
    {
        $from = $currentVersion !== null && $currentVersion !== '' ? ltrim($currentVersion, 'v') : '(tidak diketahui)';

        return "Bank `{$code}` tercatat memakai core-bank/master {$from}. Rilis ".
            ltrim($newVersion, 'v')." sudah tersedia — PR ini menaikkan constraint ".
            '`core-bank/master` di `composer.json`/`composer.lock` repo ini ke versi tersebut. '.
            "Jalankan test kontrak repo ini (`tests/Contract/`) sebelum merge.";
    }
}
