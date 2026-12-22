# On-Prem Encryption & Observability Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Close two "wajib sejak hari pertama" gaps that have zero code today: (1) on-prem packages built by Portal currently ship MASTER's raw, readable source via a live Composer VCS pull — give Portal a pluggable code-encoding seam and the ability to bundle an actual (encoded) copy of MASTER instead; (2) give every bank a structured crash-reporting hook and scheduled, retention-managed database backups (bank-side via the MASTER package, Portal-side for its own database), with a tested restore path.

**Architecture:** Two independently-shippable halves, cross-repo but with zero shared PHP classes between them (a deliberate change from the design doc's first draft — see the ruling recorded in the design doc). `webcore-style` (`core-bank/master` package) gets a `CrashReporterContract` + default `LogCrashReporter`, plus `master:backup-database`/`master:backup-restore` artisan commands self-registered on the Scheduler (same pattern as `ReportFeatureStatus`). `portal-provisioning` gets its own `CodeEncoderContract` + default `IdentityCodeEncoder` (build-time only, never shipped to a bank's runtime), a new `bundle_encoded_master` flag on `Bank`, the `PackageBuilderService` change that uses it, and its own `backup:portal-database` command.

**Tech Stack:** Laravel 13 package (`webcore-style`) tested via Orchestra Testbench; Laravel 13 app (`portal-provisioning`) reviewed by lint + manual trace (cannot execute under this sandbox's PHP 8.3 — established limitation, not new). `Symfony\Component\Process\Process` for shelling out to `mysqldump`/`gzip`/`mysql` (not Laravel's `Process` facade, to match a package context with no app-level facade root needed — see Task 2's Interfaces). No new Composer dependency in either repo.

**Spec:** `docs/superpowers/specs/2026-12-23-onprem-encryption-observability-design.md`

## Global Constraints

- Jangan pernah pakai tools berbayar. phpBolt and any real encoder are NOT integrated in this plan — only `IdentityCodeEncoder` (pass-through, no encoding) ships. A real encoder is a future swap of one container binding, not part of this plan.
- Jangan tempel apapun ke project existing milik user (`core-bank/core-bank` lama).
- `webcore-style`: verify tests via the scratch-copy PHP-8.3-downgrade workaround (established across Plan 3) — real execution, real confidence, before calling any task done.
- `portal-provisioning`: cannot execute (PHP `^8.5` required, sandbox has PHP 8.3 only) — verify via `php8.3 -l` + manual tracing against real current source (including `vendor/core-bank/master`, which can be refreshed with `composer update core-bank/master --ignore-platform-reqs --no-scripts` — this resolves and downloads fine even though the full app cannot boot or run tests).
- No secret (token, password, real crash-reporter DSN/endpoint, database credentials) may ever be written into a file `PackageBuilderService::build()` places into a bank's generated package. Only key-name placeholders, matching the existing `tenant_db_pass`/`PORTAL_API_TOKEN` pattern.
- Every new migration must be additive only (new nullable column, new table) — no altering the shape of an existing column.
- A bank with `bundle_encoded_master = false` (the default — every bank built before this plan, and every bank built after it unless explicitly opted in) must get a byte-for-byte identical package to what `PackageBuilderService::build()` produces today. This is a hard regression gate — Plan 2/3's existing `PackageBuilderServiceTest` assertions must keep passing unmodified.
- Context passed to `CrashReporterContract::report()` must never include customer/business data — only technical metadata (exception class, message, trace, bank code, master version), matching the principle already established for `master:report-status`.

## Review Focus

- A backup command that reports success when the dump is actually empty or truncated (e.g. `mysqldump` exits 0 but the process was killed mid-write, or the DB credentials were wrong and it wrote an empty file) — the command must check the output file's size before declaring success.
- `IdentityCodeEncoder`/the encode step running for a bank with `bundle_encoded_master = false` (silent regression to every existing bank) — an explicit test must assert the encoder is never invoked and the composer.json shape is unchanged for the default case.
- `retention_days` misconfigured to `0` or a negative number deleting every backup file including the one just written — must be floored to a sane minimum (at least 1) rather than trusted as given.
- `master:backup-restore`/any file-accepting command taking a bare filename from a CLI argument without confinement to the configured backup directory (path traversal via `../../etc/passwd`-style input) — must resolve and reject any path escaping the configured directory.
- The composer.json rewrite for `bundle_encoded_master = true` banks accidentally also stripping or corrupting the parts of the file unrelated to `core-bank/master` (e.g. other `require` entries, `repositories` entries a future task might add) — the rewrite must be scoped to only the fields this feature controls.

---

### Task 1: `CrashReporterContract` + `LogCrashReporter` (webcore-style)

**Files:**
- Create: `src/Support/CrashReporter/CrashReporterContract.php`
- Create: `src/Support/CrashReporter/LogCrashReporter.php`
- Modify: `src/Core/MasterServiceProvider.php` (bind the contract, register the `crash` log channel if the host hasn't defined one)
- Modify: `README.md` (new section: optional real Sentry wiring)
- Test: `tests/Support/CrashReporter/LogCrashReporterTest.php`

**Interfaces:**
- Produces: `CoreBank\Master\Support\CrashReporter\CrashReporterContract` with `public function report(\Throwable $e, array $context = []): void`. Later tasks in this plan do not consume it (no task in this plan calls it yet — it's a standalone extension point other MASTER code can adopt later, matching the plan's narrow scope). Bound in the container as a singleton, resolvable via `app(CrashReporterContract::class)`.

- [ ] **Step 1: Write the failing test**

```php
// tests/Support/CrashReporter/LogCrashReporterTest.php
use CoreBank\Master\Support\CrashReporter\LogCrashReporter;
use Illuminate\Support\Facades\Log;

public function test_report_writes_structured_json_to_the_crash_channel(): void
{
    Log::spy();

    (new LogCrashReporter())->report(new \RuntimeException('boom'), ['bank_code' => 'demo', 'master_version' => '1.1.0']);

    Log::shouldHaveReceived('channel')->with('crash')->once();
}

public function test_report_includes_exception_class_message_and_context_in_the_payload(): void
{
    $captured = null;
    Log::partialMock();
    Log::shouldReceive('channel')->with('crash')->andReturnSelf();
    Log::shouldReceive('error')->once()->with(\Mockery::on(function ($message) use (&$captured) {
        $captured = json_decode($message, true);
        return true;
    }));

    (new LogCrashReporter())->report(new \RuntimeException('boom'), ['bank_code' => 'demo']);

    $this->assertSame(\RuntimeException::class, $captured['exception']);
    $this->assertSame('boom', $captured['message']);
    $this->assertSame('demo', $captured['context']['bank_code']);
    $this->assertArrayHasKey('trace', $captured);
}

public function test_binding_resolves_the_default_implementation(): void
{
    $this->assertInstanceOf(LogCrashReporter::class, $this->app->make(\CoreBank\Master\Support\CrashReporter\CrashReporterContract::class));
}
```

- [ ] **Step 2: Run tests to verify they fail**

Run: `vendor/bin/phpunit tests/Support/CrashReporter/LogCrashReporterTest.php`
Expected: FAIL (class/interface not defined, no binding registered)

- [ ] **Step 3: Implement `CrashReporterContract` and `LogCrashReporter`**

`CrashReporterContract::report(\Throwable $e, array $context = []): void`. `LogCrashReporter::report()` calls `Log::channel('crash')->error(json_encode([...]))` with keys `exception` (`::class`), `message` (`$e->getMessage()`), `trace` (`$e->getTraceAsString()`), `context` (the passed array, verbatim — this method never inspects or filters it; callers are responsible for the "no customer data" Global Constraint).

- [ ] **Step 4: Register the binding and the default log channel in `MasterServiceProvider`**

In `register()`: `$this->app->singleton(CrashReporterContract::class, LogCrashReporter::class);`. In `boot()` (or `register()`, whichever already holds similar host-config-merging logic in this file — follow the existing pattern used for `master.*` config in this class): only if `config('logging.channels.crash')` is not already set, set it to a sane default (`['driver' => 'single', 'path' => storage_path('logs/crash.log'), 'level' => 'error']`) so the channel always resolves even if the host app never configured one, without ever overwriting a channel the host already defined.

- [ ] **Step 5: Run tests to verify they pass**

Run: `vendor/bin/phpunit tests/Support/CrashReporter/LogCrashReporterTest.php`
Expected: PASS

- [ ] **Step 6: Add the README section**

New section (same terse, mixed-Indonesian style as the existing "Instalasi bank baru — Portal status reporting (WAJIB)" section, but this one is explicitly optional, not WAJIB): how to wire the `crash` channel to a real Sentry self-hosted instance (or any other log-channel-compatible monitoring tool) — add `sentry/sentry-laravel` to the **bank's own** `composer.json` (not this package's), then set the `crash` channel's `driver` to `sentry` in the bank's own `config/logging.php`. Make explicit that this package deliberately does not do this wiring itself, since it cannot edit a host app's `bootstrap/app.php`/`config/logging.php`.

- [ ] **Step 7: Run the full existing suite (scratch-copy workaround) to confirm no regression**

Run: scratch-copy PHP-8.3-downgrade workaround (per Global Constraints), full suite excluding `tests/contract/`
Expected: PASS, no change to the pre-existing 122/122 count other than this task's new tests

- [ ] **Step 8: Commit**

```bash
git add src/Support/CrashReporter README.md src/Core/MasterServiceProvider.php tests/Support/CrashReporter
git commit -m "feat: add CrashReporterContract with a log-based default implementation"
```

---

### Task 2: `master:backup-database` command (webcore-style)

**Files:**
- Create: `src/Console/Commands/BackupDatabase.php`
- Modify: `src/Core/MasterServiceProvider.php` (register command + schedule it daily, same `runningInConsole()`-gated pattern used for `report-status`; merge default config for `master.backup.*`)
- Test: `tests/Console/Commands/BackupDatabaseTest.php`

**Interfaces:**
- Produces: artisan command `master:backup-database`, config keys `master.backup.path` (default `storage_path('app/backups')`), `master.backup.mysqldump_path` (default `'mysqldump'`), `master.backup.retention_days` (default `30`, floored to minimum `1` when read — never trust a configured `0` or negative value, per Review Focus).
- Consumes: nothing from Task 1.

- [ ] **Step 1: Write the failing tests**

```php
// tests/Console/Commands/BackupDatabaseTest.php

public function test_runs_mysqldump_with_the_tenant_connections_credentials_and_writes_a_gzipped_file(): void
{
    config(['master.backup.path' => sys_get_temp_dir().'/backup-test-'.uniqid()]);
    config(['database.connections.tenant' => ['host' => '127.0.0.1', 'database' => 'bank_demo', 'username' => 'root', 'password' => 'secret']]);

    // Fake the Process class: assert the built mysqldump command line includes
    // --host, the database name, --user, and that the password is passed via
    // MYSQL_PWD env, never as a plain CLI argument (visible in `ps`).
    // Capture the command actually run via a bindable process-runner contract
    // (see Step 3) and assert against it, then let the fake runner write a
    // small known byte string as the "dump output" so the file-size check
    // (Review Focus) has something real to verify.

    $this->artisan('master:backup-database')->assertExitCode(0);

    $files = glob(config('master.backup.path').'/*.sql.gz');
    $this->assertCount(1, $files);
    $this->assertGreaterThan(0, filesize($files[0]));
}

public function test_fails_with_a_non_zero_exit_code_and_no_file_left_behind_when_the_dump_process_fails(): void
{
    // Fake runner returns a non-zero exit code / empty output.
    $this->artisan('master:backup-database')->assertExitCode(1);
    $this->assertCount(0, glob(config('master.backup.path').'/*.sql.gz'));
}

public function test_deletes_backup_files_older_than_the_configured_retention_but_keeps_the_new_one(): void
{
    $dir = config('master.backup.path');
    mkdir($dir, 0755, true);
    $old = $dir.'/old.sql.gz';
    touch($old, now()->subDays(45)->timestamp);

    $this->artisan('master:backup-database')->assertExitCode(0);

    $this->assertFileDoesNotExist($old);
    $this->assertCount(1, glob($dir.'/*.sql.gz'));
}

public function test_retention_days_configured_as_zero_or_negative_is_floored_to_a_minimum_of_one_day(): void
{
    config(['master.backup.retention_days' => 0]);
    $dir = config('master.backup.path');
    mkdir($dir, 0755, true);
    $justWritten = $dir.'/just-now.sql.gz';
    touch($justWritten); // mtime = now

    $this->artisan('master:backup-database')->assertExitCode(0);

    // A file written in the same second as the run must never be the one
    // retention deletes, however the configured value was mis-set.
    $this->assertFileExists($justWritten);
}
```

- [ ] **Step 2: Run tests to verify they fail**

Run: `vendor/bin/phpunit tests/Console/Commands/BackupDatabaseTest.php`
Expected: FAIL (command not defined)

- [ ] **Step 3: Implement `BackupDatabase`**

Signature: `class BackupDatabase extends \Illuminate\Console\Command { protected $signature = 'master:backup-database'; }`. Body: build the `mysqldump` command line from `config('database.connections.tenant')` (`--host`, `--user`, database name as positional arg — password passed via `MYSQL_PWD` env var to the subprocess, never as a CLI argument, so it never shows up in `ps`/process listings), run it through `Symfony\Component\Process\Process` piped into `gzip` (or run `mysqldump` capturing stdout and gzip it with PHP's `gzencode()` — either is fine, pick whichever is simpler to unit-test; if using `Process` directly, inject it through a small `ProcessRunnerContract` the test can fake, mirroring how `filter_var`-style pure-function logic was made testable in Plan 3). Write to `{config('master.backup.path')}/{bank_code}-{timestamp}.sql.gz` (bank code from `config('master.code')`, i.e. `BankConfig` — follow this repo's existing convention for reading the installed bank's own code, found in `src/Core/BankConfig.php`). After a successful write, check `filesize()` of the output is greater than 0 before returning `self::SUCCESS`; otherwise delete the empty file and return `self::FAILURE` with `$this->error(...)`. Then sweep the backup directory: delete every `*.sql.gz` file whose mtime is older than `max(1, (int) config('master.backup.retention_days'))` days, but never the file just written in this same invocation.

- [ ] **Step 4: Run tests to verify they pass**

Run: `vendor/bin/phpunit tests/Console/Commands/BackupDatabaseTest.php`
Expected: PASS

- [ ] **Step 5: Register the command and its daily schedule in `MasterServiceProvider`**

Add to the existing `commands([...])` call. Add to the existing `runningInConsole()`-gated `$this->app->booted(fn () => ...)` scheduler block: `Schedule::command('master:backup-database')->daily();`. Merge default config for `master.backup.path`/`mysqldump_path`/`retention_days` the same way `master.*` config is already merged elsewhere in this file.

- [ ] **Step 6: Run the full existing suite (scratch-copy workaround)**

Run: scratch-copy PHP-8.3-downgrade workaround, full suite excluding `tests/contract/`
Expected: PASS

- [ ] **Step 7: Commit**

```bash
git add src/Console/Commands/BackupDatabase.php src/Core/MasterServiceProvider.php tests/Console/Commands/BackupDatabaseTest.php
git commit -m "feat: add master:backup-database command, scheduled daily"
```

---

### Task 3: `master:backup-restore` command + README backup docs (webcore-style)

**Files:**
- Create: `src/Console/Commands/BackupRestore.php`
- Modify: `README.md` (backup/restore documentation, same section as Task 1's crash-reporter doc or a new adjacent one)
- Test: `tests/Console/Commands/BackupRestoreTest.php`

**Interfaces:**
- Consumes: `master.backup.path`/`mysqldump_path`-sibling config from Task 2 (reads `master.backup.path` to confine accepted filenames).
- Produces: artisan command `master:backup-restore {file}`.

- [ ] **Step 1: Write the failing tests**

```php
// tests/Console/Commands/BackupRestoreTest.php

public function test_restores_a_valid_backup_file_from_the_configured_backup_directory(): void
{
    $dir = config('master.backup.path');
    mkdir($dir, 0755, true);
    file_put_contents($dir.'/demo-20261223.sql.gz', gzencode('SELECT 1;'));

    $this->artisan('master:backup-restore', ['file' => 'demo-20261223.sql.gz'])->assertExitCode(0);

    // Assert the fake process runner was invoked with the decompressed SQL
    // piped to the mysql client against the tenant connection's credentials.
}

public function test_rejects_a_filename_that_escapes_the_backup_directory(): void
{
    $this->artisan('master:backup-restore', ['file' => '../../etc/passwd'])->assertExitCode(1);
}

public function test_rejects_a_filename_that_does_not_exist_in_the_backup_directory(): void
{
    $this->artisan('master:backup-restore', ['file' => 'does-not-exist.sql.gz'])->assertExitCode(1);
}
```

- [ ] **Step 2: Run tests to verify they fail**

Run: `vendor/bin/phpunit tests/Console/Commands/BackupRestoreTest.php`
Expected: FAIL

- [ ] **Step 3: Implement `BackupRestore`**

Signature: `class BackupRestore extends \Illuminate\Console\Command { protected $signature = 'master:backup-restore {file}'; }`. Resolve the real path via `realpath(config('master.backup.path').'/'.$this->argument('file'))` and confirm it is still inside `realpath(config('master.backup.path'))` (string-prefix check on the resolved real paths) before touching it — reject with `$this->error(...)` and `self::FAILURE` otherwise, exactly per Review Focus. If the resolved file doesn't exist, same rejection. On a valid file: decompress (`gzopen`/`gzread` or shell `gunzip -c`) and pipe into the `mysql` CLI against `config('database.connections.tenant')`, same `MYSQL_PWD` env-var pattern as Task 2 (never the password as a CLI argument).

- [ ] **Step 4: Run tests to verify they pass**

Run: `vendor/bin/phpunit tests/Console/Commands/BackupRestoreTest.php`
Expected: PASS

- [ ] **Step 5: Register the command in `MasterServiceProvider`**

Add to the existing `commands([...])` call (no scheduling — this one is always manually invoked, never automatic, since restoring is destructive).

- [ ] **Step 6: Add the backup/restore README section**

Document `master:backup-database`'s schedule and config keys, and `master:backup-restore {file}`'s usage, in the same terse style as the plan's other README additions.

- [ ] **Step 7: Run the full existing suite (scratch-copy workaround)**

Run: scratch-copy PHP-8.3-downgrade workaround, full suite excluding `tests/contract/`
Expected: PASS

- [ ] **Step 8: Commit**

```bash
git add src/Console/Commands/BackupRestore.php README.md src/Core/MasterServiceProvider.php tests/Console/Commands/BackupRestoreTest.php
git commit -m "feat: add master:backup-restore command with path-traversal-safe filename handling"
```

---

### Task 4: `CodeEncoderContract` + `IdentityCodeEncoder` (portal-provisioning)

**Files:**
- Create: `app/Support/CodeEncoder/CodeEncoderContract.php`
- Create: `app/Support/CodeEncoder/IdentityCodeEncoder.php`
- Modify: `app/Providers/AppServiceProvider.php` (bind the contract)
- Test: `tests/Unit/IdentityCodeEncoderTest.php`

**Interfaces:**
- Produces: `App\Support\CodeEncoder\CodeEncoderContract` with `public function encode(string $sourcePath, string $destPath): void`. Consumed by Task 5.

- [ ] **Step 1: Write the failing test**

```php
// tests/Unit/IdentityCodeEncoderTest.php
use App\Support\CodeEncoder\IdentityCodeEncoder;

public function test_copies_the_source_directory_tree_unchanged_to_the_destination(): void
{
    $source = sys_get_temp_dir().'/encoder-src-'.uniqid();
    mkdir($source.'/sub', 0755, true);
    file_put_contents($source.'/a.php', '<?php // a');
    file_put_contents($source.'/sub/b.php', '<?php // b');
    $dest = sys_get_temp_dir().'/encoder-dest-'.uniqid();

    (new IdentityCodeEncoder())->encode($source, $dest);

    $this->assertFileEquals($source.'/a.php', $dest.'/a.php');
    $this->assertFileEquals($source.'/sub/b.php', $dest.'/sub/b.php');
}

public function test_binding_resolves_the_default_implementation(): void
{
    $this->assertInstanceOf(IdentityCodeEncoder::class, $this->app->make(\App\Support\CodeEncoder\CodeEncoderContract::class));
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: lint only (`php8.3 -l` on the new files — cannot execute PHPUnit in this repo, per Global Constraints); trace the test by hand against the not-yet-written class to confirm it would fail.

- [ ] **Step 3: Implement `CodeEncoderContract` and `IdentityCodeEncoder`**

`IdentityCodeEncoder::encode()` recursively copies every file under `$sourcePath` into `$destPath` (same relative paths), creating directories as needed, no content transformation.

- [ ] **Step 4: Verify by lint + manual trace**

Run: `php8.3 -l app/Support/CodeEncoder/CodeEncoderContract.php app/Support/CodeEncoder/IdentityCodeEncoder.php`
Expected: no syntax errors; manually trace the test above against the implementation and confirm every assertion holds.

- [ ] **Step 5: Bind it in `AppServiceProvider`**

`$this->app->singleton(CodeEncoderContract::class, IdentityCodeEncoder::class);`

- [ ] **Step 6: Commit**

```bash
git add app/Support/CodeEncoder app/Providers/AppServiceProvider.php tests/Unit/IdentityCodeEncoderTest.php
git commit -m "feat: add CodeEncoderContract with a pass-through default implementation"
```

---

### Task 5: `bundle_encoded_master` + `PackageBuilderService` encode step (portal-provisioning)

**Files:**
- Create: `database/migrations/2026_12_23_000003_add_bundle_encoded_master_to_banks_table.php`
- Modify: `app/Models/Bank.php` (add `bundle_encoded_master` to `$fillable`/casts: `'bundle_encoded_master' => 'boolean'`)
- Modify: `app/Services/PackageBuilderService.php`
- Modify: `resources/views/banks/create.blade.php` (one checkbox, matching the existing form field conventions in this file)
- Modify: `app/Http/Requests/StoreBankRequest.php` (validate the new field: `['sometimes', 'boolean']`)
- Test: `tests/Feature/PackageBuilderServiceTest.php` (extend existing file)

**Interfaces:**
- Consumes: `App\Support\CodeEncoder\CodeEncoderContract` from Task 4 (resolved via `app(CodeEncoderContract::class)` inside `PackageBuilderService::build()`).

- [ ] **Step 1: Write the failing tests**

```php
// tests/Feature/PackageBuilderServiceTest.php (new test methods)

public function test_build_produces_the_unchanged_legacy_package_when_bundle_encoded_master_is_false(): void
{
    $bank = Bank::factory()->create(['bundle_encoded_master' => false, 'master_version' => '^1.0']);

    $buildPath = app(PackageBuilderService::class)->build($bank);

    $composer = json_decode(file_get_contents("{$buildPath}/composer.json"), true);
    $this->assertSame(['core-bank/master' => '^1.0'], $composer['require']);
    $this->assertSame('vcs', $composer['repositories'][0]['type']);
    $this->assertDirectoryDoesNotExist("{$buildPath}/vendor-master");
}

public function test_build_bundles_an_encoded_copy_of_master_and_rewrites_composer_json_to_a_path_repository_when_bundle_encoded_master_is_true(): void
{
    $bank = Bank::factory()->create(['bundle_encoded_master' => true]);

    $buildPath = app(PackageBuilderService::class)->build($bank);

    $this->assertDirectoryExists("{$buildPath}/vendor-master/src");
    // Spot-check: a file known to exist in the real installed MASTER copy
    // (vendor/core-bank/master/src/Modules/ModuleCatalog.php) was copied.
    $this->assertFileExists("{$buildPath}/vendor-master/src/Modules/ModuleCatalog.php");

    $composer = json_decode(file_get_contents("{$buildPath}/composer.json"), true);
    $this->assertSame(['type' => 'path', 'url' => './vendor-master'], $composer['repositories'][0]);
    $this->assertSame(['core-bank/master' => '*'], $composer['require']);
}

public function test_build_calls_the_bound_code_encoder_only_when_bundle_encoded_master_is_true(): void
{
    $spyEncoder = new class implements CodeEncoderContract {
        public int $calls = 0;
        public function encode(string $sourcePath, string $destPath): void
        {
            $this->calls++;
            (new IdentityCodeEncoder())->encode($sourcePath, $destPath);
        }
    };
    $this->app->instance(CodeEncoderContract::class, $spyEncoder);

    app(PackageBuilderService::class)->build(Bank::factory()->create(['bundle_encoded_master' => false]));
    $this->assertSame(0, $spyEncoder->calls);

    app(PackageBuilderService::class)->build(Bank::factory()->create(['bundle_encoded_master' => true]));
    $this->assertSame(1, $spyEncoder->calls);
}
```

- [ ] **Step 2: Verify by lint + manual trace that these fail against current code**

Confirm `bundle_encoded_master` isn't a recognized column/attribute yet and `PackageBuilderService::build()` has no such branch.

- [ ] **Step 3: Write and run the migration locally (this repo's migrations ARE runnable against sqlite even though the full app isn't — confirm via the same mechanism Task 3 of Plan 3 used), add the column, fillable entry, and cast**

- [ ] **Step 4: Implement the `PackageBuilderService::build()` encode branch**

After the existing config-file-writing steps, if `$bank->bundle_encoded_master`: copy `base_path('vendor/core-bank/master/src')` to `"{$buildPath}/vendor-master/src"` via plain `mkdir`/file copy (not through the encoder — the encoder transforms content, copying the source tree into place first is a separate, always-needed step), then `app(CodeEncoderContract::class)->encode("{$buildPath}/vendor-master/src", "{$buildPath}/vendor-master/src")` (encode in place — `IdentityCodeEncoder`'s pass-through makes this a no-op today; a real future encoder would transform the files at this path). Then change `buildComposerJsonContents()`'s `repositories`/`require` shape conditionally on `$bank->bundle_encoded_master`, per the two tests above. Keep the non-bundled branch's output byte-identical to today's (Global Constraint).

- [ ] **Step 5: Add the form checkbox and request validation**

One checkbox in `create.blade.php` (matching existing field markup conventions in that file), `'bundle_encoded_master' => ['sometimes', 'boolean']` in `StoreBankRequest`.

- [ ] **Step 6: Verify by lint + manual trace**

Run: `php8.3 -l` on every changed file. Manually trace all three new tests against the implementation.

- [ ] **Step 7: Commit**

```bash
git add database/migrations/2026_12_23_000003_add_bundle_encoded_master_to_banks_table.php app/Models/Bank.php app/Services/PackageBuilderService.php resources/views/banks/create.blade.php app/Http/Requests/StoreBankRequest.php tests/Feature/PackageBuilderServiceTest.php
git commit -m "feat: bundle an encoded copy of MASTER into the build for banks that opt into it"
```

---

### Task 6: `backup:portal-database` command (portal-provisioning)

**Files:**
- Create: `app/Console/Commands/BackupPortalDatabase.php`
- Modify: `routes/console.php` (schedule it daily, following this Laravel 13 app's own scheduling convention — not `MasterServiceProvider`, Portal is not a package)
- Test: `tests/Feature/BackupPortalDatabaseTest.php`

**Interfaces:**
- Consumes: nothing from Tasks 4-5 (independent feature, own database, own connection — Portal's default `mysql`/configured connection, not `tenant`).

- [ ] **Step 1: Write the failing tests**

Same four-test shape as Task 2's `BackupDatabaseTest` (success + gzip + non-empty file; failure path leaves no file; retention sweep keeps the new file; misconfigured retention floored to 1 day) but against Portal's own default database connection and a Portal-specific config namespace (`portal.backup.*`, added to `config/services.php` or a new `config/portal.php` — follow whichever this app already uses for Portal-specific config, confirm by reading `config/services.php`'s existing `'portal' => [...]` block from Plan 3).

- [ ] **Step 2: Verify by lint + manual trace that these fail against current code**

- [ ] **Step 3: Implement `BackupPortalDatabase`**

Mirrors Task 2's `BackupDatabase` implementation exactly (same `mysqldump`/`MYSQL_PWD`-env/gzip/retention-floor/file-size-check logic), against Portal's own configured database connection instead of a `tenant` connection, named `backup:portal-database`.

- [ ] **Step 4: Verify by lint + manual trace**

- [ ] **Step 5: Schedule it in `routes/console.php`**

`Schedule::command('backup:portal-database')->daily();`

- [ ] **Step 6: Commit**

```bash
git add app/Console/Commands/BackupPortalDatabase.php routes/console.php tests/Feature/BackupPortalDatabaseTest.php
git commit -m "feat: add backup:portal-database command, scheduled daily"
```

---

### Task 7: End-to-end test tying the bundle+encode path together (portal-provisioning)

**Files:**
- Create: `tests/Feature/OnPremPackageEndToEndTest.php`

**Interfaces:**
- Consumes: everything from Tasks 4-5. Composes them the same way Plan 3's Task 8 composed Tasks 3-7 — no new production code expected.

- [ ] **Step 1: Write the end-to-end test**

```php
// tests/Feature/OnPremPackageEndToEndTest.php

public function test_a_bank_that_opts_into_bundled_encoding_gets_a_self_contained_installable_package(): void
{
    $bank = Bank::factory()->create(['bundle_encoded_master' => true, 'status' => 'pending']);

    $buildPath = app(PackageBuilderService::class)->build($bank);

    // The package must be installable with composer install and NO network
    // access: every require in composer.json must resolve either to a
    // "path" repository pointing inside the package, or to a package this
    // test doesn't need to worry about (there are none here — core-bank/master
    // is the only one PackageBuilderService ever adds).
    $composer = json_decode(file_get_contents("{$buildPath}/composer.json"), true);
    foreach ($composer['repositories'] as $repo) {
        $this->assertSame('path', $repo['type']);
    }

    // No secret ever present.
    $envExample = file_get_contents("{$buildPath}/.env.example");
    $this->assertStringNotContainsString($bank->tenant_db_pass, $envExample);
}

public function test_a_bank_that_does_not_opt_in_still_zips_and_downloads_exactly_as_before(): void
{
    // Regression guard composing the existing download() flow (Task 4 of
    // Plan 3) with a bundle_encoded_master=false bank, confirming the zip
    // still only contains the legacy file set.
}
```

- [ ] **Step 2: Verify by lint + manual trace against the real current source of every file involved**

Trace the full path: `PackageBuilderService::build()` → `BankController::download()` → `zipBuildDirectory()`, confirming the `vendor-master/` subtree (when present) is included in the zip by the existing recursive zip logic (it iterates the whole build directory, so no code change should be needed there — confirm this by reading `zipBuildDirectory()`'s actual implementation, don't assume).

- [ ] **Step 3: Commit**

```bash
git add tests/Feature/OnPremPackageEndToEndTest.php
git commit -m "test: add end-to-end contract test for the bundled-and-encoded on-prem package path"
```
