#!/usr/bin/env php
<?php

/**
 * Release-pipeline tool: setelah MASTER rilis versi baru, buka pull request
 * "bump master to X.Y.Z" ke tiap repo bank yang punya repo GitHub sendiri
 * (deploy mode Tim Luar/External) — lihat
 * docs/superpowers/specs/2026-12-09-master-arsitektur-multi-repo.md,
 * bagian "Build, Versioning & Distribusi Update" dan "Package Registry
 * Privat & Template CI/CD".
 *
 * Dijalankan oleh .github/workflows/bump-bank-repos.yml, BUKAN package
 * feature — tidak pernah terdaftar di MasterServiceProvider, tidak pernah
 * jalan di instalasi bank mana pun.
 *
 * Daftar bank diambil dari Portal (GET /api/internal/bank-repos, lihat
 * portal-provisioning\App\Http\Controllers\Api\BankRepoListController),
 * BUKAN dari database apa pun yang bisa diakses langsung dari sini — repo
 * ini tidak pernah terhubung ke database Portal.
 *
 * Variabel environment yang dibutuhkan:
 *   PORTAL_BASE_URL   - URL dasar Portal, mis. https://portal.corebank.internal
 *   BUMP_BOT_TOKEN    - token bearer bersama (lihat config/services.php Portal)
 *   NEW_VERSION       - versi MASTER yang baru dirilis, mis. 1.4.0
 *   BUMP_BOT_GH_TOKEN - token GitHub dengan akses tulis ke tiap repo bank
 *                       (PAT berbutir halus/GitHub App; TIDAK bisa disediakan
 *                       dari sandbox pengembangan ini — baca README di bawah
 *                       sebelum mengisi secret ini di GitHub Actions)
 *   DRY_RUN=1         - hanya cetak rencana (bank mana saja yang akan dibuka
 *                       PR-nya), tidak clone/push/buka PR apa pun. Dipakai
 *                       sampai ada repo bank sungguhan untuk ditarget (lihat
 *                       README bagian "Keterbatasan verifikasi").
 */

require __DIR__.'/../vendor/autoload.php';

use CoreBank\Master\Support\BankRepoBumpPlanner;

function env_required(string $key): string
{
    $value = getenv($key);

    if ($value === false || $value === '') {
        fwrite(STDERR, "Variabel environment {$key} wajib diisi.\n");
        exit(1);
    }

    return $value;
}

function run(string $command): void
{
    passthru($command, $exitCode);

    if ($exitCode !== 0) {
        fwrite(STDERR, "Command gagal (exit {$exitCode}): {$command}\n");
        exit($exitCode);
    }
}

function fetch_bank_repos(string $baseUrl, string $token): array
{
    $ch = curl_init(rtrim($baseUrl, '/').'/api/internal/bank-repos');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => ['Authorization: Bearer '.$token, 'Accept: application/json'],
        CURLOPT_TIMEOUT => 30,
    ]);

    $body = curl_exec($ch);
    $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    curl_close($ch);

    if ($body === false) {
        fwrite(STDERR, "Gagal menghubungi Portal: {$error}\n");
        exit(1);
    }

    if ($status !== 200) {
        fwrite(STDERR, "Portal mengembalikan HTTP {$status}: {$body}\n");
        exit(1);
    }

    $decoded = json_decode($body, true);

    return $decoded['bank_repos'] ?? [];
}

$portalBaseUrl = env_required('PORTAL_BASE_URL');
$bumpBotToken = env_required('BUMP_BOT_TOKEN');
$newVersion = env_required('NEW_VERSION');
$dryRun = getenv('DRY_RUN') === '1';

$bankRepos = fetch_bank_repos($portalBaseUrl, $bumpBotToken);
$plan = (new BankRepoBumpPlanner())->plan($bankRepos, $newVersion);

if ($plan === []) {
    fwrite(STDOUT, "Tidak ada bank yang perlu di-bump ke {$newVersion}.\n");
    exit(0);
}

foreach ($plan as $item) {
    fwrite(STDOUT, "- {$item['code']} ({$item['repo_url']}): branch {$item['branch']}, PR \"{$item['pr_title']}\"\n");
}

if ($dryRun) {
    fwrite(STDOUT, "DRY_RUN=1 — tidak ada clone/push/PR yang dibuka.\n");
    exit(0);
}

$ghToken = env_required('BUMP_BOT_GH_TOKEN');
$workDir = sys_get_temp_dir().'/bump-bank-repos-'.bin2hex(random_bytes(4));
mkdir($workDir);

foreach ($plan as $item) {
    $repoDir = $workDir.'/'.$item['code'];

    fwrite(STDOUT, "\n=== {$item['code']} ===\n");
    run('git clone --depth 1 '.escapeshellarg($item['repo_url']).' '.escapeshellarg($repoDir));
    run('git -C '.escapeshellarg($repoDir).' checkout -b '.escapeshellarg($item['branch']));
    run('composer require '.escapeshellarg('core-bank/master:^'.ltrim($newVersion, 'v')).' --no-interaction --no-progress --working-dir='.escapeshellarg($repoDir));
    run('git -C '.escapeshellarg($repoDir).' add composer.json composer.lock');
    run('git -C '.escapeshellarg($repoDir).' -c user.name="Core Bank Bump Bot" -c user.email="bump-bot@corebank.internal" commit -m '.escapeshellarg($item['pr_title']));
    run('git -C '.escapeshellarg($repoDir).' push '.
        '--repo='.escapeshellarg(str_replace('https://', "https://x-access-token:{$ghToken}@", $item['repo_url'])).' '.
        escapeshellarg($item['branch']));
    run('gh pr create --repo '.escapeshellarg($item['repo_url']).
        ' --title '.escapeshellarg($item['pr_title']).
        ' --body '.escapeshellarg($item['pr_body']).
        ' --head '.escapeshellarg($item['branch']));
}

fwrite(STDOUT, "\nSelesai: ".count($plan)." PR dibuka.\n");
