# Feature Activation & Status Reporting Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Let Portal be the single source of truth for which MASTER modules should be active per bank, let ops apply that to a bank's VM with one generated command, and have the bank report its real state back to Portal automatically and on a schedule.

**Architecture:** Two repos, two new artisan commands in `webcore-style` (`master:set-feature` writes `tenant_feature_flags` locally then self-reports; `master:report-status` reads `tenant_feature_flags` and POSTs it to Portal, registered on Laravel's Scheduler by the package itself), and in `portal-provisioning` a new table (`bank_feature_states`), a bearer-token-protected ingestion API, a `FeatureEnablementService` that owns desired-state + drift logic, and a UI on the existing bank show page.

**Tech Stack:** Laravel 13 (package) / Laravel 13.17 (app), PHP ^8.5, PHPUnit via Orchestra Testbench (package) and Laravel's test runner (app), Laravel's `Http` facade (Guzzle is already a resolved, non-dev dependency in both repos — no new Composer dependency needed).

**Spec:** `docs/superpowers/specs/2026-12-22-feature-activation-status-reporting-design.md` (this plan's binding authority — conflicts here resolve in its favor)

## Global Constraints

- Never use paid tools.
- Never write files directly into the user's old existing `core-bank` project — all work happens in `portal-provisioning` and `webcore-style`, which the user owns on GitHub.
- Code-delivery workflow stays as established across the whole project: edit → lint `php8.3 -l` on every changed PHP file → commit/push to GitHub → the user runs the real PHPUnit suite on their own machine (Laravel Herd, PHP 8.5.13) and pastes results back for diagnosis. `php8.3 artisan` cannot run at all in `portal-provisioning` (parse error in a dependency under PHP 8.3) — reviews there are done by reading real vendor source, never by executing artisan.
- `webcore-style` (`core-bank/master`) is tested in isolation via Orchestra Testbench (`tests/TestCase.php`, namespace `CoreBank\Master\Tests`, extends `Orchestra\Testbench\TestCase`, `RefreshDatabase` trait). New commands must be testable that way — no real `php artisan` invocation needed or expected.
- `tenant_feature_flags`'s existing schema (`module_key` unique, `active` boolean, `activated_at` nullable timestamp) is never altered.
- No secret (token, password) may ever be written into any file that `PackageBuilderService::build()` places in a bank's generated package (`bank.config.php`, `composer.json`, `starter-features.json`) — exactly the existing rule for `tenant_db_pass`, extended to the new Portal API token. The Portal token's plaintext is shown to ops exactly once (flash message) and never persisted anywhere; only its SHA-256 hash is stored.
- No new Composer dependency is needed for either repo (`guzzlehttp/guzzle` is already a resolved non-dev package in both, confirmed via each repo's `composer.lock`; no Sanctum/Passport — the new API uses a small bespoke bearer-token middleware, matching the spec's explicit decision to avoid a new auth package for one endpoint).

## Review Focus

- **A regenerated Portal token must invalidate the previous one immediately.** Ops who forgets to update a bank's `.env` after regenerating will otherwise keep silently succeeding with a token that should no longer work. (Task 4)
- **A bank that has never had a token generated (`portal_token_hash` is `null`) must get a clean 401 from the ingestion endpoint, not a crash** from comparing against a null hash. (Task 5)
- **The incoming `features` payload must only accept boolean values per module key** — a malformed report (string, null, number) must be rejected by validation rather than silently stored as truthy/falsy via PHP's loose casting, which would corrupt the drift signal ops rely on. (Task 5)
- **`master:report-status` failing (network error, Portal down, bad token) must never throw** — it runs on the shared Laravel Scheduler alongside whatever else a bank's app schedules, and an uncaught exception there must not be able to take other scheduled tasks down with it. (Task 1)
- **A module that is desired-active but has never once been reported must show as "not yet applied" from the very first moment**, not as "no drift" — this is the primary signal this whole subsystem exists to produce, and a wrong default here would make real gaps invisible. (Task 6)

---

### Task 1: `master:report-status` command + scheduler registration

**Files:**
- Create: `src/Console/Commands/ReportFeatureStatus.php`
- Modify: `src/Core/MasterServiceProvider.php`
- Test: `tests/Console/Commands/ReportFeatureStatusTest.php`

**Interfaces:**
- Consumes: `tenant_feature_flags` table (existing), `CoreBank\Master\Core\BankConfig::code()` (existing, already bound as a singleton in `MasterServiceProvider::register()`), `config('services.portal.base_url')` / `config('services.portal.token')` (new config keys — read via the `config()` helper; the host bank application defines them in its own `config/services.php` + `.env`, nothing this package ships configures them), `Composer\InstalledVersions::getPrettyVersion('core-bank/master')` (Composer's own runtime API — no new dependency, always available once a package is Composer-installed).
- Produces: artisan command `master:report-status` (no arguments), invokable both by the Scheduler and directly via `$this->call('master:report-status')` from Task 2's command. Registered in `MasterServiceProvider::boot()` on Laravel's `Illuminate\Console\Scheduling\Schedule` (resolved from the container), running every 15 minutes.

- [ ] **Step 1: Write the failing tests**

```php
<?php

namespace CoreBank\Master\Tests\Console\Commands;

use CoreBank\Master\Tests\TestCase;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class ReportFeatureStatusTest extends TestCase
{
    public function test_logs_warning_and_returns_success_when_portal_not_configured(): void
    {
        Http::fake();
        Log::shouldReceive('warning')->once();

        $this->artisan('master:report-status')->assertExitCode(0);

        Http::assertNothingSent();
    }

    public function test_sends_feature_flags_and_master_version_to_portal(): void
    {
        config(['services.portal.base_url' => 'https://portal.test', 'services.portal.token' => 'test-token']);
        DB::table('tenant_feature_flags')->insert([
            'module_key' => 'merchant', 'active' => true, 'activated_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        Http::fake(['*' => Http::response(['status' => 'ok'], 200)]);

        $this->artisan('master:report-status')->assertExitCode(0);

        Http::assertSent(function ($request) {
            return $request->url() === 'https://portal.test/api/banks/demo/feature-status'
                && $request['features']['merchant'] === true
                && $request->hasHeader('Authorization', 'Bearer test-token');
        });
    }

    public function test_logs_warning_and_does_not_throw_when_request_fails(): void
    {
        config(['services.portal.base_url' => 'https://portal.test', 'services.portal.token' => 'test-token']);
        Http::fake(fn () => throw new \Illuminate\Http\Client\ConnectionException('timeout'));
        Log::shouldReceive('warning')->once();

        $this->artisan('master:report-status')->assertExitCode(0);
    }

    public function test_registers_itself_on_the_scheduler_every_fifteen_minutes(): void
    {
        $events = $this->app->make(Schedule::class)->events();

        $this->assertTrue(collect($events)->contains(
            fn ($event) => str_contains($event->command, 'report-status') && $event->expression === '*/15 * * * *'
        ));
    }
}
```

- [ ] **Step 2: Run tests to verify they fail**

Run: `vendor/bin/phpunit tests/Console/Commands/ReportFeatureStatusTest.php -v`
Expected: FAIL with "command 'master:report-status' not defined" / class not found.

- [ ] **Step 3: Implement `ReportFeatureStatus` and register it**

`src/Console/Commands/ReportFeatureStatus.php` — class `CoreBank\Master\Console\Commands\ReportFeatureStatus extends \Illuminate\Console\Command`, `protected $signature = 'master:report-status';`. In `handle(): int`:
- Read `$baseUrl = config('services.portal.base_url'); $token = config('services.portal.token');`
- If either is empty: `Log::warning('Skipping feature status report: Portal integration is not configured.'); return self::SUCCESS;`
- Build `$features = DB::table('tenant_feature_flags')->pluck('active', 'module_key')->map(fn ($v) => (bool) $v)->all();`
- `$masterVersion = \Composer\InstalledVersions::getPrettyVersion('core-bank/master');`
- `$code = app(BankConfig::class)->code();`
- Wrap the HTTP call in try/catch(`\Throwable $e`): `$response = Http::withToken($token)->timeout(10)->post("{$baseUrl}/api/banks/{$code}/feature-status", ['master_version' => $masterVersion, 'features' => $features]);` — on catch, or on `$response->failed()`, `Log::warning('Failed to report feature status to Portal.', ['error' => ...]); `. Always `return self::SUCCESS` from this command — see Review Focus.

In `MasterServiceProvider::register()`, add (inside the existing method, alongside the other singleton bindings): `$this->commands([ReportFeatureStatus::class]);` — this is how a package registers an Artisan command without the host app needing to do anything (Laravel auto-discovers it from the package's own service provider).

In `MasterServiceProvider::boot()`, add: `$this->app->booted(function () { $this->app->make(Schedule::class)->command(ReportFeatureStatus::class)->everyFifteenMinutes(); });`

- [ ] **Step 4: Run tests to verify they pass**

Run: `vendor/bin/phpunit tests/Console/Commands/ReportFeatureStatusTest.php -v`
Expected: PASS (4 tests)

- [ ] **Step 5: Commit**

```bash
git add src/Console/Commands/ReportFeatureStatus.php src/Core/MasterServiceProvider.php tests/Console/Commands/ReportFeatureStatusTest.php
git commit -m "feat: add master:report-status command, self-registered on the Scheduler"
```

---

### Task 2: `master:set-feature` command

**Files:**
- Create: `src/Console/Commands/SetFeatureFlag.php`
- Modify: `src/Core/MasterServiceProvider.php`
- Test: `tests/Console/Commands/SetFeatureFlagTest.php`

**Interfaces:**
- Consumes: `CoreBank\Master\Modules\ModuleCatalog::registered()` (existing), `tenant_feature_flags` table, Task 1's `master:report-status` (invoked via `$this->call('master:report-status')`, Laravel's idiomatic in-command-to-command call, not `Artisan::call()`).
- Produces: artisan command `master:set-feature {module} {--active=1}`.

- [ ] **Step 1: Write the failing tests**

```php
<?php

namespace CoreBank\Master\Tests\Console\Commands;

use CoreBank\Master\Tests\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

class SetFeatureFlagTest extends TestCase
{
    public function test_rejects_unknown_module_key(): void
    {
        $this->artisan('master:set-feature', ['module' => 'does_not_exist'])->assertExitCode(1);

        $this->assertDatabaseMissing('tenant_feature_flags', ['module_key' => 'does_not_exist']);
    }

    public function test_activates_a_module_and_sets_activated_at(): void
    {
        Http::fake();

        $this->artisan('master:set-feature', ['module' => 'merchant', '--active' => '1'])->assertExitCode(0);

        $row = DB::table('tenant_feature_flags')->where('module_key', 'merchant')->first();
        $this->assertTrue((bool) $row->active);
        $this->assertNotNull($row->activated_at);
    }

    public function test_deactivates_a_module_and_preserves_prior_activated_at(): void
    {
        Http::fake();
        $originalActivatedAt = now()->subDays(3);
        DB::table('tenant_feature_flags')->insert([
            'module_key' => 'merchant', 'active' => true, 'activated_at' => $originalActivatedAt,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->artisan('master:set-feature', ['module' => 'merchant', '--active' => '0'])->assertExitCode(0);

        $row = DB::table('tenant_feature_flags')->where('module_key', 'merchant')->first();
        $this->assertFalse((bool) $row->active);
        $this->assertSame($originalActivatedAt->toDateTimeString(), $row->activated_at);
    }

    public function test_triggers_an_immediate_status_report(): void
    {
        config(['services.portal.base_url' => 'https://portal.test', 'services.portal.token' => 'test-token']);
        Http::fake(['*' => Http::response(['status' => 'ok'], 200)]);

        $this->artisan('master:set-feature', ['module' => 'merchant', '--active' => '1'])->assertExitCode(0);

        Http::assertSent(fn ($request) => $request->url() === 'https://portal.test/api/banks/demo/feature-status');
    }
}
```

- [ ] **Step 2: Run tests to verify they fail**

Run: `vendor/bin/phpunit tests/Console/Commands/SetFeatureFlagTest.php -v`
Expected: FAIL with "command 'master:set-feature' not defined" / class not found.

- [ ] **Step 3: Implement `SetFeatureFlag` and register it**

`src/Console/Commands/SetFeatureFlag.php` — `protected $signature = 'master:set-feature {module} {--active=1}';`. In `handle(): int`:
- `$module = $this->argument('module');` — if `! array_key_exists($module, ModuleCatalog::registered())`, `$this->error("Unknown module key [{$module}].\n"); return self::FAILURE;`
- `$active = filter_var($this->option('active'), FILTER_VALIDATE_BOOLEAN);`
- Check-then-write exactly as specified in the spec (never use `updateOrInsert` here — it cannot express "preserve `activated_at` on deactivation, set it only when turning on"): query existing row by `module_key`; if it exists, `update(['active' => $active, 'updated_at' => now()] + ($active ? ['activated_at' => now()] : []))`; else `insert([...all columns..., 'activated_at' => $active ? now() : null])`.
- After the write, `$this->call('master:report-status');`
- `return self::SUCCESS;`

Register in `MasterServiceProvider::register()` alongside Task 1's: `$this->commands([ReportFeatureStatus::class, SetFeatureFlag::class]);`

- [ ] **Step 4: Run tests to verify they pass**

Run: `vendor/bin/phpunit tests/Console/Commands/SetFeatureFlagTest.php -v`
Expected: PASS (4 tests)

- [ ] **Step 5: Commit**

```bash
git add src/Console/Commands/SetFeatureFlag.php src/Core/MasterServiceProvider.php tests/Console/Commands/SetFeatureFlagTest.php
git commit -m "feat: add master:set-feature command, triggers an immediate status report"
```

---

### Task 3: Migrations — `bank_feature_states` table + new `banks` columns

**Files:**
- Create: `database/migrations/2026_12_23_000001_create_bank_feature_states_table.php`
- Create: `database/migrations/2026_12_23_000002_add_portal_integration_columns_to_banks_table.php`
- Test: `tests/Feature/BankFeatureStatesSchemaTest.php`

**Interfaces:**
- Produces: table `bank_feature_states(id, bank_id FK→banks cascadeOnDelete, module_key string, desired_active boolean default false, last_reported_active boolean nullable, timestamps, unique(bank_id, module_key))`; new columns on `banks`: `portal_token_hash` (string, nullable), `reported_master_version` (string, nullable), `last_status_report_at` (timestamp, nullable).

- [ ] **Step 1: Write the failing test**

```php
<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class BankFeatureStatesSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_bank_feature_states_table_has_expected_shape(): void
    {
        $this->assertTrue(Schema::hasTable('bank_feature_states'));
        $this->assertTrue(Schema::hasColumns('bank_feature_states', [
            'id', 'bank_id', 'module_key', 'desired_active', 'last_reported_active', 'created_at', 'updated_at',
        ]));
    }

    public function test_banks_table_has_new_portal_integration_columns(): void
    {
        $this->assertTrue(Schema::hasColumns('banks', [
            'portal_token_hash', 'reported_master_version', 'last_status_report_at',
        ]));
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `vendor/bin/phpunit tests/Feature/BankFeatureStatesSchemaTest.php -v`
Expected: FAIL — tables/columns do not exist yet.

- [ ] **Step 3: Write the two migrations**

`2026_12_23_000001_create_bank_feature_states_table.php` — follow `2026_12_22_000002_create_bank_starter_features_table.php`'s exact shape (same `$table->id(); $table->foreignId('bank_id')->constrained('banks')->cascadeOnDelete(); $table->string('module_key');` pattern), adding `$table->boolean('desired_active')->default(false); $table->boolean('last_reported_active')->nullable(); $table->timestamps(); $table->unique(['bank_id', 'module_key']);`

`2026_12_23_000002_add_portal_integration_columns_to_banks_table.php` — `Schema::table('banks', function (Blueprint $table) { $table->string('portal_token_hash')->nullable(); $table->string('reported_master_version')->nullable(); $table->timestamp('last_status_report_at')->nullable(); });` with a matching `down()` that drops all three columns.

- [ ] **Step 4: Run test to verify it passes**

Run: `vendor/bin/phpunit tests/Feature/BankFeatureStatesSchemaTest.php -v`
Expected: PASS

- [ ] **Step 5: Commit**

```bash
git add database/migrations/2026_12_23_000001_create_bank_feature_states_table.php database/migrations/2026_12_23_000002_add_portal_integration_columns_to_banks_table.php tests/Feature/BankFeatureStatesSchemaTest.php
git commit -m "feat: add bank_feature_states table and portal-integration columns on banks"
```

---

### Task 4: Portal token issuance

**Files:**
- Modify: `app/Models/Bank.php`
- Modify: `routes/web.php`
- Modify: `app/Http/Controllers/BankController.php`
- Modify: `resources/views/banks/show.blade.php`
- Test: `tests/Feature/PortalTokenRegenerationTest.php`

**Interfaces:**
- Consumes: Task 3's `portal_token_hash` column.
- Produces: `Bank::setPortalToken(string $plaintext): void`, `Bank::verifyPortalToken(string $plaintext): bool` — both consumed by Task 5's middleware. Route `POST /banks/{bank}/regenerate-token` named `banks.regenerate-token`.

- [ ] **Step 1: Write the failing tests**

```php
<?php

namespace Tests\Feature;

use App\Models\Bank;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PortalTokenRegenerationTest extends TestCase
{
    use RefreshDatabase;

    public function test_regenerating_token_stores_a_sha256_hash_not_the_plaintext(): void
    {
        $user = User::factory()->create();
        $bank = Bank::factory()->create();

        $response = $this->actingAs($user)->post(route('banks.regenerate-token', $bank));

        $bank->refresh();
        $this->assertNotNull($bank->portal_token_hash);
        $this->assertSame(64, strlen($bank->portal_token_hash));
        $response->assertSessionHas('portal_token_plaintext');
        $this->assertNotSame(session('portal_token_plaintext'), $bank->portal_token_hash);
    }

    public function test_regenerating_invalidates_the_previous_token(): void
    {
        $user = User::factory()->create();
        $bank = Bank::factory()->create();

        $this->actingAs($user)->post(route('banks.regenerate-token', $bank));
        $firstToken = session('portal_token_plaintext');
        $bank->refresh();
        $this->assertTrue($bank->verifyPortalToken($firstToken));

        $this->actingAs($user)->post(route('banks.regenerate-token', $bank));
        $bank->refresh();

        $this->assertFalse($bank->verifyPortalToken($firstToken));
    }

    public function test_verify_portal_token_is_false_when_no_token_was_ever_generated(): void
    {
        $bank = Bank::factory()->create();

        $this->assertFalse($bank->verifyPortalToken('anything'));
    }
}
```

- [ ] **Step 2: Run tests to verify they fail**

Run: `vendor/bin/phpunit tests/Feature/PortalTokenRegenerationTest.php -v`
Expected: FAIL — route/methods not defined.

- [ ] **Step 3: Implement**

`app/Models/Bank.php`: add `'portal_token_hash'` to the existing `#[Hidden([...])]` attribute list (alongside `tenant_db_pass`). Add two public methods:
```php
public function setPortalToken(string $plaintext): void
{
    $this->portal_token_hash = hash('sha256', $plaintext);
    $this->save();
}

public function verifyPortalToken(string $plaintext): bool
{
    return $this->portal_token_hash !== null
        && hash_equals($this->portal_token_hash, hash('sha256', $plaintext));
}
```

`routes/web.php`: add `Route::middleware('auth')->post('/banks/{bank}/regenerate-token', [BankController::class, 'regenerateToken'])->name('banks.regenerate-token');`

`app/Http/Controllers/BankController.php`: add
```php
public function regenerateToken(Bank $bank): RedirectResponse
{
    $plaintext = Str::random(40);
    $bank->setPortalToken($plaintext);

    return redirect()->route('banks.show', $bank)->with('portal_token_plaintext', $plaintext);
}
```
(add `use Illuminate\Support\Str;` import)

`resources/views/banks/show.blade.php`: add a form `<form method="POST" action="{{ route('banks.regenerate-token', $bank) }}">` with the button "Generate/Regenerate Portal Token"; above it, `@if (session('portal_token_plaintext'))` show the plaintext once in a `<code>` block with a one-line warning that it will not be shown again.

- [ ] **Step 4: Run tests to verify they pass**

Run: `vendor/bin/phpunit tests/Feature/PortalTokenRegenerationTest.php -v`
Expected: PASS (3 tests)

- [ ] **Step 5: Commit**

```bash
git add app/Models/Bank.php routes/web.php app/Http/Controllers/BankController.php resources/views/banks/show.blade.php tests/Feature/PortalTokenRegenerationTest.php
git commit -m "feat: add Portal API token issuance for banks (hashed, shown once)"
```

---

### Task 5: Feature-status ingestion API + bearer-token middleware

**Files:**
- Create: `app/Http/Middleware/AuthenticateBankApiToken.php`
- Create: `app/Http/Controllers/Api/BankFeatureStatusController.php`
- Create: `app/Models/BankFeatureState.php`
- Create: `routes/api.php`
- Modify: `bootstrap/app.php`
- Test: `tests/Feature/BankFeatureStatusApiTest.php`

**Interfaces:**
- Consumes: `Bank::verifyPortalToken()` (Task 4), `bank_feature_states`/new `banks` columns (Task 3).
- Produces: `POST /api/banks/{code}/feature-status`; `BankFeatureState` Eloquent model (`fillable = ['bank_id', 'module_key', 'desired_active', 'last_reported_active']`), consumed by Task 6's `FeatureEnablementService`.

- [ ] **Step 1: Write the failing tests**

```php
<?php

namespace Tests\Feature;

use App\Models\Bank;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BankFeatureStatusApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_rejects_request_without_a_valid_token(): void
    {
        $bank = Bank::factory()->create(['code' => 'demo']);
        $bank->setPortalToken('correct-token');

        $response = $this->postJson('/api/banks/demo/feature-status', ['features' => ['merchant' => true]], [
            'Authorization' => 'Bearer wrong-token',
        ]);

        $response->assertUnauthorized();
    }

    public function test_rejects_request_when_bank_never_generated_a_token(): void
    {
        Bank::factory()->create(['code' => 'demo']);

        $response = $this->postJson('/api/banks/demo/feature-status', ['features' => []], [
            'Authorization' => 'Bearer anything',
        ]);

        $response->assertUnauthorized();
    }

    public function test_accepts_valid_token_and_upserts_feature_states(): void
    {
        $bank = Bank::factory()->create(['code' => 'demo']);
        $bank->setPortalToken('correct-token');

        $response = $this->postJson('/api/banks/demo/feature-status', [
            'master_version' => '1.2.3',
            'features' => ['merchant' => true],
        ], ['Authorization' => 'Bearer correct-token']);

        $response->assertOk();
        $bank->refresh();
        $this->assertSame('1.2.3', $bank->reported_master_version);
        $this->assertNotNull($bank->last_status_report_at);
        $this->assertDatabaseHas('bank_feature_states', [
            'bank_id' => $bank->id, 'module_key' => 'merchant', 'last_reported_active' => true,
        ]);
    }

    public function test_creates_a_row_for_a_module_key_unknown_to_portal(): void
    {
        $bank = Bank::factory()->create(['code' => 'demo']);
        $bank->setPortalToken('correct-token');

        $this->postJson('/api/banks/demo/feature-status', [
            'features' => ['some_retired_module' => false],
        ], ['Authorization' => 'Bearer correct-token'])->assertOk();

        $this->assertDatabaseHas('bank_feature_states', [
            'bank_id' => $bank->id, 'module_key' => 'some_retired_module', 'last_reported_active' => false,
        ]);
    }

    public function test_rejects_non_boolean_feature_values(): void
    {
        $bank = Bank::factory()->create(['code' => 'demo']);
        $bank->setPortalToken('correct-token');

        $response = $this->postJson('/api/banks/demo/feature-status', [
            'features' => ['merchant' => 'yes'],
        ], ['Authorization' => 'Bearer correct-token']);

        $response->assertUnprocessable();
    }
}
```

- [ ] **Step 2: Run tests to verify they fail**

Run: `vendor/bin/phpunit tests/Feature/BankFeatureStatusApiTest.php -v`
Expected: FAIL — route `/api/banks/demo/feature-status` does not exist (404), so even the "should 401" tests fail with the wrong status.

- [ ] **Step 3: Implement**

`app/Models/BankFeatureState.php`: `protected $fillable = ['bank_id', 'module_key', 'desired_active', 'last_reported_active'];`

`app/Http/Middleware/AuthenticateBankApiToken.php` — `handle($request, \Closure $next)`:
```php
$bank = \App\Models\Bank::where('code', $request->route('code'))->first();
$token = $request->bearerToken();

if (! $bank || ! $token || ! $bank->verifyPortalToken($token)) {
    abort(401);
}

$request->attributes->set('resolved_bank', $bank);

return $next($request);
```
(Resolving the `Bank` by `code` manually here — do NOT change `Bank`'s `getRouteKeyName()`; that would silently change the URL shape of the existing `banks.show`/`banks.download` routes, which key by numeric ID today.)

`app/Http/Controllers/Api/BankFeatureStatusController.php` — `store(Request $request)`:
```php
$bank = $request->attributes->get('resolved_bank');

$validated = $request->validate([
    'master_version' => ['nullable', 'string', 'max:50'],
    'features' => ['required', 'array'],
    'features.*' => ['required', 'boolean'],
]);

$bank->update([
    'reported_master_version' => $validated['master_version'] ?? null,
    'last_status_report_at' => now(),
]);

foreach ($validated['features'] as $moduleKey => $active) {
    \App\Models\BankFeatureState::updateOrCreate(
        ['bank_id' => $bank->id, 'module_key' => $moduleKey],
        ['last_reported_active' => $active]
    );
}

return response()->json(['status' => 'ok']);
```

`routes/api.php` (new file):
```php
use App\Http\Controllers\Api\BankFeatureStatusController;
use App\Http\Middleware\AuthenticateBankApiToken;
use Illuminate\Support\Facades\Route;

Route::post('/banks/{code}/feature-status', [BankFeatureStatusController::class, 'store'])
    ->middleware(AuthenticateBankApiToken::class);
```

`bootstrap/app.php`: add `api: __DIR__.'/../routes/api.php',` to the existing `withRouting(...)` call (alongside `web:`, `commands:`, `health:`).

- [ ] **Step 4: Run tests to verify they pass**

Run: `vendor/bin/phpunit tests/Feature/BankFeatureStatusApiTest.php -v`
Expected: PASS (5 tests)

- [ ] **Step 5: Commit**

```bash
git add app/Http/Middleware/AuthenticateBankApiToken.php app/Http/Controllers/Api/BankFeatureStatusController.php app/Models/BankFeatureState.php routes/api.php bootstrap/app.php tests/Feature/BankFeatureStatusApiTest.php
git commit -m "feat: add bearer-token-protected feature-status ingestion API"
```

---

### Task 6: `FeatureEnablementService`

**Files:**
- Modify: `app/Models/Bank.php`
- Create: `app/Services/FeatureEnablementService.php`
- Test: `tests/Feature/FeatureEnablementServiceTest.php`

**Interfaces:**
- Consumes: `CoreBank\Master\Modules\ModuleCatalog::registered()`, `BankStarterFeature`, `BankFeatureState` (Task 5).
- Produces: `FeatureEnablementService::syncAndList(Bank $bank): \Illuminate\Support\Collection<int, BankFeatureState>`; `FeatureEnablementService::setDesired(Bank $bank, string $moduleKey, bool $active): BankFeatureState`; `FeatureEnablementService::generateCommand(string $moduleKey, bool $active): string`; `FeatureEnablementService::drift(BankFeatureState $state, Bank $bank, int $freshnessMinutes = 30): ?string` (returns `null`, `'not_applied'`, or `'should_be_off'`) — all consumed by Task 7's controller/view.

- [ ] **Step 1: Write the failing tests**

```php
<?php

namespace Tests\Feature;

use App\Models\Bank;
use App\Models\BankFeatureState;
use App\Models\BankStarterFeature;
use App\Services\FeatureEnablementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FeatureEnablementServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_sync_creates_a_row_for_every_registered_module(): void
    {
        $bank = Bank::factory()->create();

        $states = (new FeatureEnablementService())->syncAndList($bank);

        $this->assertTrue($states->contains('module_key', 'merchant'));
    }

    public function test_sync_defaults_desired_active_true_for_starter_features(): void
    {
        $bank = Bank::factory()->create();
        BankStarterFeature::create(['bank_id' => $bank->id, 'module_key' => 'merchant']);

        $states = (new FeatureEnablementService())->syncAndList($bank);

        $this->assertTrue($states->firstWhere('module_key', 'merchant')->desired_active);
    }

    public function test_sync_is_idempotent_and_does_not_duplicate_rows(): void
    {
        $bank = Bank::factory()->create();
        $service = new FeatureEnablementService();

        $service->syncAndList($bank);
        $service->syncAndList($bank);

        $this->assertSame(1, BankFeatureState::where('bank_id', $bank->id)->where('module_key', 'merchant')->count());
    }

    public function test_set_desired_updates_the_row(): void
    {
        $bank = Bank::factory()->create();
        $service = new FeatureEnablementService();
        $service->syncAndList($bank);

        $state = $service->setDesired($bank, 'merchant', true);

        $this->assertTrue($state->fresh()->desired_active);
    }

    public function test_generate_command_produces_the_exact_copyable_string(): void
    {
        $command = (new FeatureEnablementService())->generateCommand('merchant', true);

        $this->assertSame('php artisan master:set-feature merchant --active=1', $command);
    }

    public function test_drift_is_null_when_desired_false_and_never_reported(): void
    {
        $bank = Bank::factory()->create();
        $state = BankFeatureState::create(['bank_id' => $bank->id, 'module_key' => 'merchant', 'desired_active' => false]);

        $this->assertNull((new FeatureEnablementService())->drift($state, $bank));
    }

    public function test_drift_is_not_applied_when_desired_true_and_never_reported(): void
    {
        $bank = Bank::factory()->create();
        $state = BankFeatureState::create(['bank_id' => $bank->id, 'module_key' => 'merchant', 'desired_active' => true]);

        $this->assertSame('not_applied', (new FeatureEnablementService())->drift($state, $bank));
    }

    public function test_drift_is_not_applied_when_desired_true_and_report_is_stale(): void
    {
        $bank = Bank::factory()->create(['last_status_report_at' => now()->subHours(2)]);
        $state = BankFeatureState::create([
            'bank_id' => $bank->id, 'module_key' => 'merchant', 'desired_active' => true, 'last_reported_active' => true,
        ]);

        $this->assertSame('not_applied', (new FeatureEnablementService())->drift($state, $bank));
    }

    public function test_drift_is_should_be_off_when_desired_false_but_reported_active(): void
    {
        $bank = Bank::factory()->create(['last_status_report_at' => now()]);
        $state = BankFeatureState::create([
            'bank_id' => $bank->id, 'module_key' => 'merchant', 'desired_active' => false, 'last_reported_active' => true,
        ]);

        $this->assertSame('should_be_off', (new FeatureEnablementService())->drift($state, $bank));
    }

    public function test_drift_is_null_when_desired_matches_a_recent_report(): void
    {
        $bank = Bank::factory()->create(['last_status_report_at' => now()]);
        $state = BankFeatureState::create([
            'bank_id' => $bank->id, 'module_key' => 'merchant', 'desired_active' => true, 'last_reported_active' => true,
        ]);

        $this->assertNull((new FeatureEnablementService())->drift($state, $bank));
    }
}
```

- [ ] **Step 2: Run tests to verify they fail**

Run: `vendor/bin/phpunit tests/Feature/FeatureEnablementServiceTest.php -v`
Expected: FAIL — class not found.

- [ ] **Step 3: Implement**

`app/Models/Bank.php`: add relation
```php
public function featureStates(): HasMany
{
    return $this->hasMany(BankFeatureState::class);
}
```
(add `use App\Models\BankFeatureState;` import — `HasMany` import already exists from `starterFeatures()`)

`app/Services/FeatureEnablementService.php`:
```php
class FeatureEnablementService
{
    public function syncAndList(Bank $bank): Collection
    {
        $starterKeys = $bank->starterFeatures->pluck('module_key')->all();
        $existingKeys = $bank->featureStates->pluck('module_key')->all();

        foreach (ModuleCatalog::registered() as $moduleKey => $label) {
            if (in_array($moduleKey, $existingKeys, true)) {
                continue;
            }

            BankFeatureState::create([
                'bank_id' => $bank->id,
                'module_key' => $moduleKey,
                'desired_active' => in_array($moduleKey, $starterKeys, true),
            ]);
        }

        return $bank->featureStates()->orderBy('module_key')->get();
    }

    public function setDesired(Bank $bank, string $moduleKey, bool $active): BankFeatureState
    {
        $state = $bank->featureStates()->where('module_key', $moduleKey)->firstOrFail();
        $state->update(['desired_active' => $active]);

        return $state;
    }

    public function generateCommand(string $moduleKey, bool $active): string
    {
        return 'php artisan master:set-feature '.$moduleKey.' --active='.($active ? '1' : '0');
    }

    public function drift(BankFeatureState $state, Bank $bank, int $freshnessMinutes = 30): ?string
    {
        if ($state->desired_active) {
            $neverReportedActive = $state->last_reported_active !== true;
            $stale = $bank->last_status_report_at === null
                || $bank->last_status_report_at->lt(now()->subMinutes($freshnessMinutes));

            return ($neverReportedActive || $stale) ? 'not_applied' : null;
        }

        return $state->last_reported_active === true ? 'should_be_off' : null;
    }
}
```
(`last_status_report_at` must be cast to a Carbon instance on `Bank` — check whether `Bank` already casts timestamps; if `last_status_report_at` isn't auto-cast, add it to `Bank::casts()` alongside the existing `tenant_db_pass` entry: `'last_status_report_at' => 'datetime'`.)

- [ ] **Step 4: Run tests to verify they pass**

Run: `vendor/bin/phpunit tests/Feature/FeatureEnablementServiceTest.php -v`
Expected: PASS (9 tests)

- [ ] **Step 5: Commit**

```bash
git add app/Models/Bank.php app/Services/FeatureEnablementService.php tests/Feature/FeatureEnablementServiceTest.php
git commit -m "feat: add FeatureEnablementService for desired-state sync, commands, and drift"
```

---

### Task 7: UI — feature table on the bank show page

**Files:**
- Modify: `app/Http/Controllers/BankController.php`
- Modify: `routes/web.php`
- Modify: `resources/views/banks/show.blade.php`
- Test: `tests/Feature/BankFeatureUiTest.php`

**Interfaces:**
- Consumes: `FeatureEnablementService` (Task 6).
- Produces: route `POST /banks/{bank}/features/{moduleKey}` named `banks.features.update`.

- [ ] **Step 1: Write the failing tests**

```php
<?php

namespace Tests\Feature;

use App\Models\Bank;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BankFeatureUiTest extends TestCase
{
    use RefreshDatabase;

    public function test_show_page_lists_registered_modules_with_desired_state(): void
    {
        $user = User::factory()->create();
        $bank = Bank::factory()->create();

        $response = $this->actingAs($user)->get(route('banks.show', $bank));

        $response->assertOk();
        $response->assertSee('merchant');
    }

    public function test_toggling_desired_state_persists_and_redirects_back(): void
    {
        $user = User::factory()->create();
        $bank = Bank::factory()->create();
        $this->actingAs($user)->get(route('banks.show', $bank)); // triggers sync

        $response = $this->actingAs($user)->post(route('banks.features.update', [$bank, 'merchant']), ['active' => '1']);

        $response->assertRedirect(route('banks.show', $bank));
        $this->assertDatabaseHas('bank_feature_states', [
            'bank_id' => $bank->id, 'module_key' => 'merchant', 'desired_active' => true,
        ]);
    }

    public function test_drift_indicator_shows_not_applied_when_desired_true_but_unreported(): void
    {
        $user = User::factory()->create();
        $bank = Bank::factory()->create();
        $this->actingAs($user)->get(route('banks.show', $bank));
        $this->actingAs($user)->post(route('banks.features.update', [$bank, 'merchant']), ['active' => '1']);

        $response = $this->actingAs($user)->get(route('banks.show', $bank));

        $response->assertSee('not_applied');
    }

    public function test_generated_command_is_rendered_on_the_page(): void
    {
        $user = User::factory()->create();
        $bank = Bank::factory()->create();

        $response = $this->actingAs($user)->get(route('banks.show', $bank));

        $response->assertSee('php artisan master:set-feature merchant --active=0', false);
    }
}
```

- [ ] **Step 2: Run tests to verify they fail**

Run: `vendor/bin/phpunit tests/Feature/BankFeatureUiTest.php -v`
Expected: FAIL — route `banks.features.update` undefined, show page doesn't render the feature table yet.

- [ ] **Step 3: Implement**

`routes/web.php`: add `Route::middleware('auth')->post('/banks/{bank}/features/{moduleKey}', [BankController::class, 'updateFeature'])->name('banks.features.update');`

`app/Http/Controllers/BankController.php`:
```php
public function show(Bank $bank): View
{
    $service = new FeatureEnablementService();
    $states = $service->syncAndList($bank);

    return view('banks.show', [
        'bank' => $bank,
        'featureStates' => $states,
        'moduleLabels' => ModuleCatalog::registered(),
        'drift' => $states->mapWithKeys(fn ($state) => [$state->module_key => $service->drift($state, $bank)]),
        'commands' => $states->mapWithKeys(fn ($state) => [
            $state->module_key => $service->generateCommand($state->module_key, ! $state->desired_active),
        ]),
    ]);
}

public function updateFeature(Bank $bank, string $moduleKey, Request $request): RedirectResponse
{
    (new FeatureEnablementService())->setDesired($bank, $moduleKey, $request->boolean('active'));

    return redirect()->route('banks.show', $bank);
}
```
(add `use App\Services\FeatureEnablementService;`, `use CoreBank\Master\Modules\ModuleCatalog;` (already imported for `create()`), `use Illuminate\Http\Request;` imports as needed)

Note the `commands` key: the copy-pasteable command toggles to the OPPOSITE of current desired state — the whole point is giving ops the exact command to run to FLIP the current state, not to reapply what's already desired. Reflect this in the view: show the command next to a clear label like "To turn this {{ $state->desired_active ? 'off' : 'on' }}, run:".

`resources/views/banks/show.blade.php`: add a table with one row per `$featureStates` item: module label (`$moduleLabels[$state->module_key] ?? $state->module_key`), a small inline form posting to `banks.features.update` with a toggle button, the `last_reported_active` badge, the `$drift[$state->module_key]` badge (only rendered when not null), and a `<code>` block with `$commands[$state->module_key]`.

- [ ] **Step 4: Run tests to verify they pass**

Run: `vendor/bin/phpunit tests/Feature/BankFeatureUiTest.php -v`
Expected: PASS (4 tests)

- [ ] **Step 5: Commit**

```bash
git add app/Http/Controllers/BankController.php routes/web.php resources/views/banks/show.blade.php tests/Feature/BankFeatureUiTest.php
git commit -m "feat: add feature activation table with drift indicators to the bank show page"
```

---

### Task 8: End-to-end contract test

**Files:**
- Test: `tests/Feature/FeatureActivationEndToEndTest.php` (no production code — composes Tasks 3-7's already-merged interfaces)

**Interfaces:**
- Consumes: everything from Tasks 3-7 (migrations, `Bank::setPortalToken()`/`verifyPortalToken()`, the ingestion API, `FeatureEnablementService`, the UI routes).

- [ ] **Step 1: Write the test**

```php
<?php

namespace Tests\Feature;

use App\Models\Bank;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FeatureActivationEndToEndTest extends TestCase
{
    use RefreshDatabase;

    public function test_full_cycle_desired_state_drift_then_resolved_by_a_real_report(): void
    {
        $user = User::factory()->create();
        $bank = Bank::factory()->create(['code' => 'demo']);
        $bank->setPortalToken('bank-token');

        // Ops sets desired state via the UI.
        $this->actingAs($user)->get(route('banks.show', $bank)); // sync
        $this->actingAs($user)
            ->post(route('banks.features.update', [$bank, 'merchant']), ['active' => '1'])
            ->assertRedirect();

        // Before the bank has ever reported, Portal shows the gap.
        $before = $this->actingAs($user)->get(route('banks.show', $bank));
        $before->assertSee('not_applied');

        // The bank's own master:report-status equivalent call lands.
        $this->postJson('/api/banks/demo/feature-status', [
            'master_version' => '1.0.0',
            'features' => ['merchant' => true],
        ], ['Authorization' => 'Bearer bank-token'])->assertOk();

        // Portal now shows it resolved, with the reported version visible.
        $after = $this->actingAs($user)->get(route('banks.show', $bank));
        $after->assertDontSee('not_applied');
        $after->assertSee('1.0.0');
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `vendor/bin/phpunit tests/Feature/FeatureActivationEndToEndTest.php -v`
Expected: FAIL only if any earlier task's piece is missing or wired incorrectly — if Tasks 3-7 are all correctly merged, this should need no new production code at all, only possibly a one-line addition to `banks.show`'s view to surface `reported_master_version` if it isn't already displayed (if Task 7 didn't add it — add `{{ $bank->reported_master_version }}` near the existing last-report info if the assertion fails on that alone).

- [ ] **Step 3: Fix anything this test surfaces, re-run to green, no unrelated changes**

- [ ] **Step 4: Commit**

```bash
git add tests/Feature/FeatureActivationEndToEndTest.php
git commit -m "test: add end-to-end contract test for feature activation and status reporting"
```
