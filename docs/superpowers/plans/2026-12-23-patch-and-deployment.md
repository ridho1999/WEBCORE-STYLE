# Patch & Deployment Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Let Portal build a patch file from the diff of two already-built bank packages, and let any installed MASTER (any bank VM) check and apply that patch — validating the installed version, backing up DB and files first, and rolling both back automatically on any failure during apply.

**Architecture:** `portal-provisioning` gets a pure-diffing `PatchBuildService` (no rebuild, no encoder re-invocation) that compares two `PackageBuilderService`-built directories and zips a manifest + changed/added file payload + new migration files. `webcore-style` gets a `PatchInspector` (opens a patch zip, parses the manifest, checks the installed version against `manifest.from_version`, computes per-file drift warnings, lists pending migrations, scans for forbidden filenames) consumed by two new artisan commands: `master:patch-check` (read-only, prints the inspector's report) and `master:patch-apply` (re-runs the same checks, then takes the Plan-5 backup/restore lock, backs up DB via the existing backup logic plus a file-tree snapshot, writes/removes files, runs new migrations, and rolls both DB and files back on any failure).

**Tech Stack:** PHP 8.5, Laravel 13 (webcore-style), Laravel (portal-provisioning), PHPUnit/Orchestra Testbench, Composer `InstalledVersions` runtime API (already used in Plan 5), `ZipArchive`.

**Spec:** `docs/superpowers/specs/2026-12-09-master-arsitektur-multi-repo.md` (section "Patch & Deployment") and `docs/superpowers/specs/2026-12-23-patch-and-deployment-design.md` (this plan's own design doc — read both; the design doc's Keputusan Desain section is the authority for exact manifest shape, lock reuse, and the version-gate-is-hard/drift-is-soft distinction).

## Global Constraints

- No paid tools, anywhere.
- No secrets (credentials, tokens, DSNs) in any patch file, ever — checked at BOTH build time (portal-provisioning) and apply time (webcore-style), independently of each other.
- `master:patch-apply` must be idempotent for migrations: use Laravel's own `php artisan migrate --force`, never re-run a migration already recorded in the `migrations` table.
- Checksums are SHA-256 everywhere (`hash_file('sha256', $path)` / `hash('sha256', $contents)`).
- `master:patch-apply` and `master:patch-check` must derive the lock-file path identically to the existing Plan-5 commands: `rtrim(config('master.backup.path'), DIRECTORY_SEPARATOR).'/.lock'` — copy this exact expression, do not introduce a new config key or a new lock-path convention.
- The version-gate (installed version must equal `manifest.from_version`) is a hard gate with no `--force` override, in both `patch:check` and `patch:apply`.
- Commit per task, write the failing test first, then the minimal implementation, per TDD.
- No destructive database schema changes anywhere in this plan.

## Review Focus

- **A migration fails partway through `patch:apply` after some files were already written**: the file-tree snapshot taken before any write must restore those files to their exact prior byte content, not just the database — Task 3's rollback test must assert on actual file contents after a simulated mid-apply failure, not just the command's exit code.
- **Installed version does not match `manifest.from_version`**: both commands must refuse before taking the lock, before creating any backup, and before touching any file — Task 2/3's tests must assert zero side effects (no lock file created, no backup directory populated, no vendor file touched) when this gate fails.
- **`master:patch-apply` runs while `master:backup-database`/`master:backup-restore` (Plan 5) holds the lock**: Task 3's test must simulate the shared lock file already held by another process and assert `patch:apply` fails fast (no `flock` blocking wait) rather than silently proceeding.
- **A patch zip (however produced) contains a forbidden filename** (`.env`, `*.key`, `*.pem`) in its `files/` payload: Task 3 must reject it before writing any file, via a hand-crafted zip in the test (not relying on `PatchBuildService` having filtered it) — this is the independent apply-side check the design doc requires.
- **Both build directories handed to `PatchBuildService::build()` are non-bundled** (`bundle_encoded_master=false`, no `vendor-master/` present): Task 1 must reject with a clear message rather than silently producing an empty or misleading patch.

---

### Task 1: PatchBuildService + `patch:create` command (portal-provisioning)

**Files:**
- Create: `app/Services/PatchBuildService.php`
- Create: `app/Console/Commands/PatchCreate.php`
- Modify: `app/Providers/AppServiceProvider.php` (register the command)
- Test: `tests/Feature/PatchBuildServiceTest.php`
- Test: `tests/Feature/PatchCreateCommandTest.php`

**Interfaces:**
- Produces: `PatchBuildService::build(string $fromBuildPath, string $toBuildPath, string $changelog): string` — returns the absolute path to the generated `.zip`. Throws `\RuntimeException` (message must name which side is missing `vendor-master/src`) if either path lacks a `vendor-master/src` directory. Throws `\RuntimeException` (message must name the offending relative path) if a file under `vendor-master/{src,resources,database}` in either build is named exactly `.env` or matches `/\.(key|pem)$/i` — reject before writing anything to the zip.
- Manifest shape written as `manifest.json` inside the zip root (this is the cross-repo contract Task 2/3 in webcore-style consume — match it byte-for-byte):
  ```json
  {
    "patch_type": "master",
    "from_version": "<version key read from {$fromBuildPath}/vendor-master/composer.json>",
    "to_version": "<version key read from {$toBuildPath}/vendor-master/composer.json>",
    "changelog": "<the $changelog argument, verbatim>",
    "created_at": "<ISO-8601 UTC, e.g. (new \\DateTimeImmutable('now', new \\DateTimeZone('UTC')))->format(DATE_ATOM)>",
    "changed_files": [{"path": "src/Services/Foo.php", "from_sha256": "...", "to_sha256": "..."}],
    "added_files": [{"path": "src/Services/Bar.php", "to_sha256": "..."}],
    "removed_files": [{"path": "src/Services/Old.php", "from_sha256": "..."}],
    "new_migrations": ["2026_12_23_000010_add_bar_table.php"]
  }
  ```
  `path` values are relative to `vendor-master/` (e.g. `src/Services/Foo.php`, `resources/views/foo.blade.php`, `database/migrations/<file>.php`) — NOT relative to `vendor-master/src/` alone; include the `src/`/`resources/`/`database/` prefix so the apply side (Task 2/3) has an unambiguous, self-describing relative path per entry.
- Diffing walks `vendor-master/src`, `vendor-master/resources`, `vendor-master/database/migrations` recursively (skip `vendor-master/database/migrations` from the generic changed/added/removed walk — handle it separately as described next) under both paths; a file present in both with equal SHA-256 is skipped; present in both with different SHA-256 goes in `changed_files`; present only in `to` goes in `added_files`; present only in `from` goes in `removed_files`.
- `new_migrations`: filenames present under `{$toBuildPath}/vendor-master/database/migrations/` but not under `{$fromBuildPath}/vendor-master/database/migrations/` (set difference by filename). Each such file is copied into the zip under `migrations/<filename>`. Migration files are NOT also subject to the generic changed/added/removed walk (a migration already applied at a bank should never be silently "changed" by a later patch — only brand-new migration files are ever shipped).
- Zip layout: `manifest.json` at root; `files/<path>` for every entry in `changed_files` + `added_files` (content from `$toBuildPath`); `migrations/<filename>` for every entry in `new_migrations`.
- `patch:create {bank_code} {from-path} {to-path} {--changelog=}` signature for `PatchCreate`: resolves `Bank::where('code', $bankCode)->firstOrFail()` only to validate the bank code exists (for a clear error if it doesn't — the patch itself is not bank-specific data, just named for the operator's convenience in the output filename), calls `PatchBuildService::build($fromPath, $toPath, $this->option('changelog') ?? '')`, writes the result to `storage_path("app/patches/{$bankCode}-patch-".now()->format('YmdHis').'.zip')` (move the service's returned temp path there), prints the final path, returns `self::SUCCESS`. On the service throwing `\RuntimeException`, catch it, `$this->error($e->getMessage())`, return `self::FAILURE`.

- [ ] **Step 1: Write the failing tests for `PatchBuildService`**

Build two tiny synthetic "build directories" in a temp dir per test (e.g. `sys_get_temp_dir().'/patch-build-test-'.uniqid()`), each with `vendor-master/composer.json` (containing just `{"version": "1.1.0"}` / `{"version": "1.2.0"}`), `vendor-master/src/Foo.php`, etc. — enough to exercise every branch. Example assertions:

```php
public function test_build_produces_a_manifest_with_correct_changed_added_removed_and_versions(): void
{
    $from = $this->makeBuildDir('1.1.0', [
        'src/Foo.php' => 'old-foo',
        'src/Gone.php' => 'bye',
    ]);
    $to = $this->makeBuildDir('1.2.0', [
        'src/Foo.php' => 'new-foo',
        'src/Bar.php' => 'brand-new',
    ]);

    $zipPath = app(PatchBuildService::class)->build($from, $to, 'added Bar, removed Gone');

    $manifest = $this->readManifestFromZip($zipPath);

    $this->assertSame('1.1.0', $manifest['from_version']);
    $this->assertSame('1.2.0', $manifest['to_version']);
    $this->assertSame('added Bar, removed Gone', $manifest['changelog']);
    $this->assertSame(['src/Foo.php'], array_column($manifest['changed_files'], 'path'));
    $this->assertSame(['src/Bar.php'], array_column($manifest['added_files'], 'path'));
    $this->assertSame(['src/Gone.php'], array_column($manifest['removed_files'], 'path'));
}

public function test_build_rejects_a_from_path_without_bundled_master(): void
{
    $from = sys_get_temp_dir().'/patch-build-test-'.uniqid(); // no vendor-master/ at all
    mkdir($from, 0755, true);
    $to = $this->makeBuildDir('1.2.0', ['src/Foo.php' => 'x']);

    $this->expectException(\RuntimeException::class);

    app(PatchBuildService::class)->build($from, $to, '');
}

public function test_build_rejects_a_dot_env_file_under_vendor_master(): void
{
    $from = $this->makeBuildDir('1.1.0', ['src/Foo.php' => 'a']);
    $to = $this->makeBuildDir('1.2.0', ['src/Foo.php' => 'b', '.env' => 'SECRET=1']);

    $this->expectException(\RuntimeException::class);

    app(PatchBuildService::class)->build($from, $to, '');
}

public function test_build_detects_new_migration_files_without_treating_them_as_changed_files(): void
{
    $from = $this->makeBuildDir('1.1.0', ['src/Foo.php' => 'a'], migrations: []);
    $to = $this->makeBuildDir('1.2.0', ['src/Foo.php' => 'a'], migrations: ['2026_12_23_000010_add_bar_table.php' => '<?php // migration']);

    $zipPath = app(PatchBuildService::class)->build($from, $to, '');
    $manifest = $this->readManifestFromZip($zipPath);

    $this->assertSame(['2026_12_23_000010_add_bar_table.php'], $manifest['new_migrations']);
    $this->assertSame([], $manifest['changed_files']);
}
```

Write `makeBuildDir(string $version, array $srcFiles, array $migrations = []): string` and `readManifestFromZip(string $zipPath): array` as private test helpers (create the directory structure and a `ZipArchive`-based read respectively).

- [ ] **Step 2: Run the tests to verify they fail**

Run: `vendor/bin/phpunit tests/Feature/PatchBuildServiceTest.php` (or the project's established PHP-8.3-incompatible-sandbox path: lint with `php8.3 -l` plus a from-scratch `Illuminate\Foundation\Application` harness, the same technique established in this plan's predecessor — see `.superpowers/sdd/` history of the On-Prem Encryption & Observability plan for the exact harness shape if this app still cannot execute Feature tests directly in this sandbox)
Expected: FAIL with "class PatchBuildService not found"

- [ ] **Step 3: Implement `PatchBuildService`**

Implement exactly the behavior described in Interfaces above. Use `ZipArchive` to write the output zip to a temp path (e.g. `tempnam(sys_get_temp_dir(), 'patch_').'.zip'`) and return that path (the command, not the service, is responsible for moving it to `storage_path('app/patches/...')` — keeps the service itself free of any Laravel storage-path assumption, testable with plain temp dirs).

- [ ] **Step 4: Run the tests to verify they pass**

Run: `vendor/bin/phpunit tests/Feature/PatchBuildServiceTest.php`
Expected: PASS

- [ ] **Step 5: Write the failing test for `patch:create`**

```php
public function test_patch_create_writes_the_zip_to_storage_and_prints_its_path(): void
{
    $bank = Bank::factory()->create(['code' => 'demo']);
    $from = $this->makeBuildDir('1.1.0', ['src/Foo.php' => 'a']);
    $to = $this->makeBuildDir('1.2.0', ['src/Foo.php' => 'b']);

    $this->artisan('patch:create', [
        'bank_code' => 'demo',
        'from-path' => $from,
        'to-path' => $to,
        '--changelog' => 'test patch',
    ])->assertExitCode(0);

    $this->assertCount(1, glob(storage_path('app/patches/demo-patch-*.zip')));
}

public function test_patch_create_fails_loudly_for_an_unknown_bank_code(): void
{
    $this->artisan('patch:create', [
        'bank_code' => 'nonexistent',
        'from-path' => '/tmp/whatever-from',
        'to-path' => '/tmp/whatever-to',
    ])->assertExitCode(1);
}
```

- [ ] **Step 6: Run test to verify it fails**

Run: `vendor/bin/phpunit tests/Feature/PatchCreateCommandTest.php`
Expected: FAIL with "command 'patch:create' is not defined" (or similar)

- [ ] **Step 7: Implement `PatchCreate` and register it**

Implement exactly as described in Interfaces above. Register `PatchCreate::class` in `AppServiceProvider`'s existing commands-registration call (read the file first — follow whatever pattern `BuildBank`/`BackupPortalDatabase` already use there).

- [ ] **Step 8: Run tests to verify they pass**

Run: `vendor/bin/phpunit tests/Feature/PatchCreateCommandTest.php tests/Feature/PatchBuildServiceTest.php`
Expected: PASS

- [ ] **Step 9: Commit**

```bash
git add app/Services/PatchBuildService.php app/Console/Commands/PatchCreate.php app/Providers/AppServiceProvider.php tests/Feature/PatchBuildServiceTest.php tests/Feature/PatchCreateCommandTest.php
git commit -m "feat: add PatchBuildService and patch:create command"
```

---

### Task 2: `PatchManifest` + `PatchInspector` + `master:patch-check` (webcore-style)

**Files:**
- Create: `src/Support/Patch/PatchManifest.php`
- Create: `src/Support/Patch/PatchInspector.php`
- Create: `src/Console/Commands/PatchCheck.php`
- Modify: `src/Core/MasterServiceProvider.php` (register `PatchCheck` command)
- Test: `tests/Support/Patch/PatchInspectorTest.php`
- Test: `tests/Console/Commands/PatchCheckTest.php`

**Interfaces:**
- Consumes: the manifest JSON shape produced by Task 1's `PatchBuildService` (exact field names given there — `patch_type`, `from_version`, `to_version`, `changelog`, `created_at`, `changed_files`, `added_files`, `removed_files`, `new_migrations`), and the zip layout (`manifest.json` root, `files/<path>`, `migrations/<filename>`).
- Produces (consumed by Task 3): `PatchManifest` — a readonly value object with public readonly properties mirroring the manifest fields 1:1 (`string $patchType`, `string $fromVersion`, `string $toVersion`, `string $changelog`, `string $createdAt`, `array $changedFiles`, `array $addedFiles`, `array $removedFiles`, `array $newMigrations`), plus a static factory `PatchManifest::fromArray(array $data): self`.
- Produces (consumed by Task 3): `PatchInspector::inspect(string $zipPath): PatchInspectionReport` where `PatchInspectionReport` is a readonly value object with: `public readonly PatchManifest $manifest`, `public readonly bool $versionMatches` (installed `core-bank/master` version via `Composer\InstalledVersions::getVersion('core-bank/master')`, normalized the same way `installedMasterVersion()` does in `PackageBuilderService` — strip nothing extra here since `InstalledVersions::getVersion()` already returns the plain form like `"1.1.0.0"`; compare against `manifest.from_version` using whatever normalization makes `"1.1.0"` from the patch match `"1.1.0.0"` from Composer — use `InstalledVersions::getPrettyVersion('core-bank/master')` stripped of a leading `v`/`V`, matching `PackageBuilderService::installedMasterVersion()` exactly, so both sides compare the same normalized form), `public readonly array $driftWarnings` (one string per `changed_files`/`removed_files` entry whose currently-installed file at `rtrim(config('master.patch.install_path', base_path('vendor/core-bank/master')), DIRECTORY_SEPARATOR).'/'.$path` has a SHA-256 different from `from_sha256`, or is missing entirely — message must name the path; `PatchInspector` reads this config with an inline default rather than relying on `MasterServiceProvider::boot()` having filled it, since `PatchInspector` must also work standalone/unit-tested without the provider booted), `public readonly array $forbiddenFiles` (any path under `files/` in the zip matching `.env` exactly or `/\.(key|pem)$/i`), `public readonly bool $safeToApply` (true only if `versionMatches` is true AND `forbiddenFiles` is empty — drift warnings alone do NOT make this false, per the design doc's hard-gate/soft-warning split).
- `PatchInspector` takes no constructor dependencies beyond what it reads directly from `Composer\InstalledVersions` and the filesystem (`base_path()`) — no DI needed for a value-object-returning read path; keep it a plain class with one public method.
- `master:patch-check {path}` signature for `PatchCheck`: calls `PatchInspector::inspect($this->argument('path'))`, then prints: from/to version, whether they match the installed version (and the installed version itself), every drift warning, every forbidden file found, and every entry in `new_migrations` prefixed "would run:". Returns `self::SUCCESS` if `safeToApply` is true, else `self::FAILURE`. **Never writes anything** — no lock, no backup, no file write, under any circumstance, including when it finds problems.

- [ ] **Step 1: Write the failing tests for `PatchManifest` and `PatchInspector`**

Build a tiny real zip fixture per test using `ZipArchive` directly in the test (not Task 1's service — this repo must not depend on portal-provisioning's code; build the fixture zip by hand to the documented manifest shape). Example assertions:

```php
public function test_inspect_reports_version_match_when_installed_version_equals_from_version(): void
{
    // Testbench's own composer.lock/installed.json in this sandbox has
    // core-bank/master installed at some known version — read it via
    // InstalledVersions::getPrettyVersion('core-bank/master') in the test
    // itself to build a manifest whose from_version matches it exactly,
    // rather than hardcoding an assumed version string.
    $installed = ltrim(\Composer\InstalledVersions::getPrettyVersion('core-bank/master') ?? '', 'vV');
    $zip = $this->makePatchZip(fromVersion: $installed, toVersion: '99.0.0');

    $report = (new PatchInspector())->inspect($zip);

    $this->assertTrue($report->versionMatches);
    $this->assertTrue($report->safeToApply);
}

public function test_inspect_reports_version_mismatch(): void
{
    $zip = $this->makePatchZip(fromVersion: '0.0.1-definitely-not-installed', toVersion: '99.0.0');

    $report = (new PatchInspector())->inspect($zip);

    $this->assertFalse($report->versionMatches);
    $this->assertFalse($report->safeToApply);
}

public function test_inspect_flags_forbidden_dot_env_in_payload_regardless_of_version_match(): void
{
    $installed = ltrim(\Composer\InstalledVersions::getPrettyVersion('core-bank/master') ?? '', 'vV');
    $zip = $this->makePatchZip(fromVersion: $installed, toVersion: '99.0.0', extraPayloadFiles: ['.env' => 'SECRET=1']);

    $report = (new PatchInspector())->inspect($zip);

    $this->assertContains('.env', $report->forbiddenFiles);
    $this->assertFalse($report->safeToApply);
}

public function test_inspect_reports_drift_without_blocking_apply(): void
{
    // Pick a real file under vendor/core-bank/master/src that exists in
    // this sandbox's installed copy, build a manifest whose changed_files
    // entry for that path carries a from_sha256 that does NOT match the
    // file's real current hash, and assert it shows up in driftWarnings
    // while safeToApply stays true (assuming version matches and nothing
    // forbidden).
    $installed = ltrim(\Composer\InstalledVersions::getPrettyVersion('core-bank/master') ?? '', 'vV');
    $zip = $this->makePatchZip(
        fromVersion: $installed,
        toVersion: '99.0.0',
        changedFiles: [['path' => 'src/Services/MenuPermissionService.php', 'from_sha256' => 'not-the-real-hash', 'to_sha256' => 'irrelevant-here']],
    );

    $report = (new PatchInspector())->inspect($zip);

    $this->assertNotEmpty($report->driftWarnings);
    $this->assertTrue($report->safeToApply);
}
```

Write a `makePatchZip(string $fromVersion, string $toVersion, array $changedFiles = [], array $extraPayloadFiles = []): string` test helper building a real zip with `manifest.json` + `files/` entries to the documented shape.

- [ ] **Step 2: Run test to verify it fails**

Run: `vendor/bin/phpunit tests/Support/Patch/PatchInspectorTest.php` (same sandbox-execution note as Task 1 — this repo's own established scratch-copy PHP-8.3-downgrade technique, already proven for every prior task in this codebase, applies here too)
Expected: FAIL with "class PatchManifest / PatchInspector not found"

- [ ] **Step 3: Implement `PatchManifest` and `PatchInspector`**

Implement exactly as described in Interfaces above.

- [ ] **Step 4: Run tests to verify they pass**

Run: `vendor/bin/phpunit tests/Support/Patch/PatchInspectorTest.php`
Expected: PASS

- [ ] **Step 5: Write the failing test for `master:patch-check`**

```php
public function test_patch_check_exits_zero_and_prints_safe_to_apply_report(): void
{
    $installed = ltrim(\Composer\InstalledVersions::getPrettyVersion('core-bank/master') ?? '', 'vV');
    $zip = $this->makePatchZip(fromVersion: $installed, toVersion: '99.0.0');

    $this->artisan('master:patch-check', ['path' => $zip])
        ->assertExitCode(0)
        ->expectsOutputToContain('99.0.0');
}

public function test_patch_check_exits_nonzero_on_version_mismatch_and_writes_nothing(): void
{
    $zip = $this->makePatchZip(fromVersion: '0.0.1-definitely-not-installed', toVersion: '99.0.0');
    $lockPath = rtrim(config('master.backup.path'), DIRECTORY_SEPARATOR).'/.lock';

    $this->artisan('master:patch-check', ['path' => $zip])->assertExitCode(1);

    $this->assertFileDoesNotExist($lockPath);
}
```

- [ ] **Step 6: Run test to verify it fails**

Run: `vendor/bin/phpunit tests/Console/Commands/PatchCheckTest.php`
Expected: FAIL with "command 'master:patch-check' is not defined"

- [ ] **Step 7: Implement `PatchCheck` and register it**

Implement exactly as described in Interfaces above. Add `PatchCheck::class` to the `$this->commands([...])` call in `MasterServiceProvider::register()` alongside the existing four commands (read the current array first, append to it — do not remove or reorder the existing entries).

- [ ] **Step 8: Run tests to verify they pass**

Run: `vendor/bin/phpunit tests/Console/Commands/PatchCheckTest.php tests/Support/Patch/PatchInspectorTest.php`
Expected: PASS

- [ ] **Step 9: Commit**

```bash
git add src/Support/Patch/PatchManifest.php src/Support/Patch/PatchInspector.php src/Console/Commands/PatchCheck.php src/Core/MasterServiceProvider.php tests/Support/Patch/PatchInspectorTest.php tests/Console/Commands/PatchCheckTest.php
git commit -m "feat: add PatchInspector and master:patch-check command"
```

---

### Task 3: `master:patch-apply` (webcore-style)

**Files:**
- Create: `src/Console/Commands/PatchApply.php`
- Modify: `src/Core/MasterServiceProvider.php` (register `PatchApply` command; add a `master.patch.install_path` config default-fill, same pattern as the existing `master.backup.*` fills in `boot()`)
- Test: `tests/Console/Commands/PatchApplyTest.php`

**Interfaces:**
- Consumes: Task 2's `PatchInspector::inspect(string $zipPath): PatchInspectionReport` (same `safeToApply`/`versionMatches`/`driftWarnings`/`forbiddenFiles`/`manifest` shape), and the existing Plan-5 `ProcessRunnerContract`/`SymfonyProcessRunner` binding (reuse the SAME bound instance the container already provides for `master:backup-database`/`master:backup-restore` — do not construct a new one) to invoke the backup/restore logic.
- **Install-path config, ruling (resolved now, not left to the implementer):** neither existing Plan-5 command (`BackupDatabase`, `BackupRestore`) reads or writes under `base_path('vendor/...')` at all — both are confirmed (grep) to touch only `config('master.backup.path')`, a directory fully independent of where MASTER itself is installed. `PatchApply` is the first command in this codebase that must read/write the installed package's own files, so there is no existing precedent to reuse mechanically, and the design doc's literal `base_path('vendor/core-bank/master/'.$path)` wording is not directly testable in this repo's own Testbench suite (where `base_path()` resolves to the testbench skeleton app, which has no nested self-referencing copy of this very package). Add `config('master.patch.install_path')`, default-filled in `MasterServiceProvider::boot()` the exact same way the existing `master.backup.*` keys are (`if (config('master.patch.install_path') === null) { config(['master.patch.install_path' => base_path('vendor/core-bank/master')]); }`) — production behavior is unchanged (the default IS the design doc's literal path), and tests override it to a temp directory the same way they already override `master.backup.path`. Every place `PatchApply` would otherwise write `base_path('vendor/core-bank/master/'.$path)` instead reads `rtrim(config('master.patch.install_path'), DIRECTORY_SEPARATOR).'/'.$path`.
- `master:patch-apply {path}` signature for `PatchApply`:
  1. Call `PatchInspector::inspect($path)`. If `!$report->safeToApply`, print why (version mismatch and/or forbidden files, matching `patch:check`'s own messages) and return `self::FAILURE` — do this BEFORE acquiring the lock, so no lock file is created and no backup directory is touched on this path.
  2. Acquire the lock: `$lockPath = rtrim(config('master.backup.path'), DIRECTORY_SEPARATOR).'/.lock'; $lock = fopen($lockPath, 'c'); if ($lock === false || ! flock($lock, LOCK_EX | LOCK_NB)) { $this->error('Another backup, restore, or patch is already running.'); return self::FAILURE; }` — copy this exact pattern from `BackupDatabase`/`BackupRestore` (read both files first to match their exact surrounding structure, including the `finally` block that releases the lock).
  3. Inside the lock, in a `try`/`finally` (release lock in `finally`):
     a. Invoke the same backup logic `master:backup-database` runs: `Artisan::call('master:backup-database')`; if its exit code is non-zero, `Log::error(...)`, print a failure message, return `self::FAILURE` (no files touched yet, nothing to roll back beyond releasing the lock).
     b. Snapshot every file in `$report->manifest->changedFiles` and `$report->manifest->removedFiles` (by `path`) from its CURRENT location at `rtrim(config('master.patch.install_path'), DIRECTORY_SEPARATOR).'/'.$path` into a tar.gz under `config('master.backup.path')` (e.g. `patch-file-snapshot-<timestamp>.tar.gz`, built with `Symfony\Component\Process\Process` running `tar` via the SAME bound `ProcessRunnerContract`, or with PHP's own `PharData` — pick whichever the codebase already has a precedent for; `SymfonyProcessRunner` already exists and is bound, prefer reusing it over introducing `PharData` fresh). A file listed in `removedFiles` that does not currently exist is not an error (nothing to snapshot or remove); skip it.
     c. Open the patch zip again, write every `files/<path>` entry (for `changedFiles` + `addedFiles`) to `rtrim(config('master.patch.install_path'), DIRECTORY_SEPARATOR).'/'.$path` (creating parent directories as needed), delete every `removedFiles` path that currently exists, copy every `migrations/<filename>` entry to `rtrim(config('master.patch.install_path'), DIRECTORY_SEPARATOR).'/database/migrations/'.$filename`.
     d. `Artisan::call('migrate', ['--force' => true])`; if its exit code is non-zero, treat as apply failure (go to rollback below).
     e. On success of c and d: `Log::info(...)` with the new version, print it, return `self::SUCCESS`.
     f. On any `\Throwable` from steps c or d: `Log::error(...)` naming what failed, restore the DB via the same mechanism `master:backup-restore` uses (call `Artisan::call('master:backup-restore', ['file' => <the backup filename just created in step a>])` — `master:backup-database` must print or make discoverable the filename it just wrote; read `BackupDatabase.php` first to find how it names/reports the file, and use that same value here rather than guessing a pattern), restore every snapshotted file from the tar.gz written in step b, print a failure message naming which file/migration failed and that rollback was attempted, return `self::FAILURE`.
- Register `PatchApply::class` in the same `$this->commands([...])` call as Task 2's `PatchCheck::class`.

- [ ] **Step 1: Write the failing tests for `master:patch-apply`**

Reuse the `fakeRunner`/`makePatchZip` test helper patterns from `BackupDatabaseTest`/`PatchInspectorTest` (read both first). Key assertions:

```php
public function test_patch_apply_refuses_on_version_mismatch_without_locking_or_backing_up(): void
{
    $zip = $this->makePatchZip(fromVersion: '0.0.1-definitely-not-installed', toVersion: '99.0.0');
    config(['master.backup.path' => sys_get_temp_dir().'/patch-apply-test-'.uniqid()]);

    $this->artisan('master:patch-apply', ['path' => $zip])->assertExitCode(1);

    $this->assertFileDoesNotExist(rtrim(config('master.backup.path'), '/').'/.lock');
    $this->assertDirectoryDoesNotExist(config('master.backup.path'));
}

public function test_patch_apply_refuses_fast_when_lock_already_held(): void
{
    config(['master.backup.path' => sys_get_temp_dir().'/patch-apply-test-'.uniqid()]);
    mkdir(config('master.backup.path'), 0700, true);
    $lockPath = rtrim(config('master.backup.path'), '/').'/.lock';
    $held = fopen($lockPath, 'c');
    flock($held, LOCK_EX);

    $installed = ltrim(\Composer\InstalledVersions::getPrettyVersion('core-bank/master') ?? '', 'vV');
    $zip = $this->makePatchZip(fromVersion: $installed, toVersion: '99.0.0');

    $this->artisan('master:patch-apply', ['path' => $zip])->assertExitCode(1);

    flock($held, LOCK_UN);
}

public function test_patch_apply_writes_files_and_runs_new_migrations_on_success(): void
{
    // Build a zip targeting a throwaway file path under a fake
    // vendor/core-bank/master root — point base_path() at a temp dir for
    // this test (the existing BackupDatabaseTest/BackupRestoreTest pattern
    // already isolates filesystem side effects similarly; follow the same
    // approach here rather than writing into this repo's real src/ tree).
    // ... construct zip, run command, assertFileEquals the new content.
}

public function test_patch_apply_rolls_back_files_and_database_when_a_migration_throws(): void
{
    // Provide a migrations/ payload file whose class throws in up(), assert
    // after the command runs (exit code 1) that every changed/removed file
    // is back to its EXACT pre-apply byte content (read the snapshot
    // tar.gz's extracted content and diff against what's on disk now).
}

public function test_patch_apply_rejects_a_forbidden_filename_in_the_payload_before_writing_anything(): void
{
    $installed = ltrim(\Composer\InstalledVersions::getPrettyVersion('core-bank/master') ?? '', 'vV');
    $zip = $this->makePatchZip(fromVersion: $installed, toVersion: '99.0.0', extraPayloadFiles: ['.env' => 'SECRET=1']);

    $this->artisan('master:patch-apply', ['path' => $zip])->assertExitCode(1);
}
```

Flesh out the two commented scenarios (success write + rollback) concretely: in each test, `config(['master.patch.install_path' => sys_get_temp_dir().'/patch-apply-install-'.uniqid()])`, pre-populate that directory with the "before" files the test needs (e.g. `src/Services/Foo.php` containing known content), build a zip whose `files/`/`migrations/` payload targets paths under that same install root, run the command, then assert file contents directly under the configured install path (not under this repo's real `src/` tree).

- [ ] **Step 2: Run tests to verify they fail**

Run: `vendor/bin/phpunit tests/Console/Commands/PatchApplyTest.php`
Expected: FAIL with "command 'master:patch-apply' is not defined"

- [ ] **Step 3: Implement `PatchApply` and register it**

Implement exactly as described in Interfaces above, resolving the `base_path()`-isolation approach decided in Step 1.

- [ ] **Step 4: Run tests to verify they pass**

Run: `vendor/bin/phpunit tests/Console/Commands/PatchApplyTest.php`
Expected: PASS

- [ ] **Step 5: Run the full test suite to confirm no regression**

Run: `vendor/bin/phpunit tests/Console tests/Core tests/Http tests/Modules tests/Pagination tests/Services tests/Support` (the established exclusion of `tests/contract/` — a pre-existing, unrelated casing bug — still applies)
Expected: PASS, all tests including the pre-existing 149

- [ ] **Step 6: Commit**

```bash
git add src/Console/Commands/PatchApply.php src/Core/MasterServiceProvider.php tests/Console/Commands/PatchApplyTest.php
git commit -m "feat: add master:patch-apply with shared-lock backup, file snapshot, and automatic rollback"
```

---
