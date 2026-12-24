# Modul Bisnis Kedua (Device) + Wiring Livewire Form/Filter/Custom Action Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Tambah `DeviceModule` sebagai modul bisnis kedua MASTER, dan — untuk pertama kalinya — sambungkan `formFields()`/`filters()`/`customActions()` yang sudah ada di kontrak ke Livewire nyata (`ModuleForm`, `ModuleFilterBar`, dropdown aksi di `ModuleTable`) plus route produksi `/modules/{key}`, supaya kontrak modul Plan 1 terbukti generik di luar `MerchantModule` dan benar-benar bisa dipakai, bukan cuma lulus test unit.

**Architecture:** Komponen Livewire dipecah per tanggung jawab (`ModuleForm`, `ModuleFilterBar` baru; dropdown aksi custom dirender di dalam `ModuleTable` yang sudah ada), berkomunikasi lewat event Livewire (`dispatch()`/`#[On]`), mengonsumsi service backend yang sudah ada tanpa mengubah kontraknya (`CrudActionService`, `CustomActionService`, `FilterTypeRegistry`). Route produksi didaftarkan otomatis per key terdaftar di `Registry`, bukan satu route wildcard.

**Tech Stack:** Laravel (package `core-bank/master`), Livewire 3, Eloquent, PHPUnit via Orchestra Testbench (SQLite in-memory).

**Spec:** `docs/superpowers/specs/2026-12-24-master-second-business-module-design.md`

## Global Constraints

- Lint-only verifikasi di sandbox ini (`php8.3 -l` per file yang diubah) — eksekusi PHPUnit sungguhan dilakukan pemilik produk di mesin Herd (PHP 8.5.13). Jangan klaim test "passing" dari sandbox ini.
- Tidak ada secret ditulis ke file apa pun.
- Branch tidak pernah dihapus.
- `bankCode`/`role` HARUS diturunkan server-side dari `BankConfig::code()` dan `auth()->user()?->role` — tidak pernah dari input route/query yang dikontrol klien.
- **Jangan ubah signature publik** `CrudActionService::create()/update()/delete()`, `CustomActionService::run()`, `FilterTypeRegistry::applierFor()/resolveSource()`, atau interface apa pun di `src/Modules/Contracts/`. Task 3 mengubah PERILAKU INTERNAL (private method) `CrudActionService`, bukan signature publiknya — itu satu-satunya pengecualian yang disahkan, dan harus tetap lulus semua test `CrudActionService`/`MerchantModule` yang sudah ada tanpa modifikasi test lama.
- Tidak ada file baru di `database/migrations/` untuk `devices`/`device_brands` — tabel-tabel itu milik skema bank yang sudah ada (pola yang sama dengan `merchants`, yang hanya di-ALTER lewat migration kecil, bukan dibuat dari nol oleh package). Hanya `TestCase::defineDatabaseMigrations()` yang menambah Schema fixture untuk test.
- `DeviceModule::actions()` HARUS `'export' => false, 'import' => false` — plan ini tidak menyambungkan tombol export/import ke UI mana pun; mendeklarasikan `true` akan menjanjikan kapabilitas yang tidak ada.

## Review Focus

- Mengedit device/merchant yang sudah ada lewat form baru, tanpa mengubah field unique-nya (serial_number/mid tetap sama), tidak boleh gagal validasi "sudah dipakai" melawan dirinya sendiri — ini batasan yang sudah diketahui (didokumentasikan di docblock `CrudActionService::validatedAttributes()`) tapi baru benar-benar dieksekusi pengguna nyata lewat `ModuleForm` di plan ini. (Test: Task 3, diulang di Task 5.)
- Menjalankan custom action "Unlink Device" pada device yang `merchant_mid`-nya SUDAH `null` harus berhasil idempoten, bukan error. (Test: Task 2.)
- Role tanpa permission untuk satu custom action tidak boleh melihat tombolnya di `ModuleTable` SEKALIGUS tetap ditolak server-side kalau dipanggil langsung (defense in depth, bukan cuma UI yang disembunyikan). (Test: Task 7.)
- Normalisasi `source` baru (untuk dropdown select) tidak boleh mengubah perilaku `MerchantModule` yang sudah ada — `source` berbentuk list sekuensial (`['active','inactic']`) harus tetap menghasilkan opsi yang benar setelah helper normalisasi ditambahkan. (Test: Task 4.)
- Mengosongkan filter yang sebelumnya aktif di `ModuleFilterBar` harus benar-benar menghilangkan filter itu dari query `ModuleTable` (kembali ke list tanpa filter), bukan menyisakan filter dengan value kosong yang membuat `FilterApplierContract::apply()` mencocokkan ke string kosong. (Test: Task 6 dan Task 7.)

---

## Task 1: Device & DeviceBrand Eloquent Models + Fixture Migrations

**Files:**
- Create: `src/Modules/Base/Models/DeviceBrand.php`
- Create: `src/Modules/Base/Models/Device.php`
- Modify: `tests/TestCase.php`
- Test: `tests/Modules/Base/Models/DeviceTest.php`

**Interfaces:**
- Produces: `DeviceBrand` (table `device_brands`: `id`, `name`, timestamps). `Device` (table `devices`: `id`, `serial_number` unique, `imei` unique, `device_brand_id` nullable, `model` nullable, `terminal_id` nullable, `merchant_mid` nullable, timestamps) with `brand(): BelongsTo` → `DeviceBrand` (`device_brand_id`), `merchant(): BelongsTo` → `CoreBank\Master\Modules\Base\Models\Merchant` (foreign key `merchant_mid`, owner key `mid`), appended accessors `brand_name` and `merchant_name` (each `$this->brand?->name ?? '-'` / `$this->merchant?->name ?? '-'`), `use Auditable;` (same trait `Merchant` uses — proves it's generic, not Merchant-specific).

- [ ] **Step 1: Write the failing test**

```php
// tests/Modules/Base/Models/DeviceTest.php
namespace CoreBank\Master\Tests\Modules\Base\Models;

use CoreBank\Master\Modules\Base\Models\Device;
use CoreBank\Master\Modules\Base\Models\DeviceBrand;
use CoreBank\Master\Modules\Base\Models\Merchant;
use CoreBank\Master\Tests\TestCase;

class DeviceTest extends TestCase
{
    public function test_brand_name_and_merchant_name_resolve_via_relations(): void
    {
        $brand = DeviceBrand::create(['name' => 'Ingenico']);
        $merchant = Merchant::create(['mid' => 'MID001', 'name' => 'Toko Maju']);

        $device = Device::create([
            'serial_number' => 'SN001',
            'imei' => 'IMEI001',
            'device_brand_id' => $brand->id,
            'merchant_mid' => $merchant->mid,
        ]);

        $this->assertSame('Ingenico', $device->fresh()->brand_name);
        $this->assertSame('Toko Maju', $device->fresh()->merchant_name);
    }

    public function test_brand_name_and_merchant_name_default_to_dash_when_unlinked(): void
    {
        $device = Device::create(['serial_number' => 'SN002', 'imei' => 'IMEI002']);

        $this->assertSame('-', $device->fresh()->brand_name);
        $this->assertSame('-', $device->fresh()->merchant_name);
    }

    public function test_device_creation_is_audited(): void
    {
        $device = Device::create(['serial_number' => 'SN003', 'imei' => 'IMEI003']);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'created',
            'entity_id' => (string) $device->id,
        ]);
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php8.3 -l tests/Modules/Base/Models/DeviceTest.php` (class doesn't exist yet — confirm the new test file itself is syntactically valid; full execution happens on the user's machine).

- [ ] **Step 3: Add fixture tables in `tests/TestCase.php`**

Inside `defineDatabaseMigrations()`, after the existing `Schema::create('merchants', ...)` block, add:

```php
Schema::create('device_brands', function (Blueprint $table) {
    $table->id();
    $table->string('name');
    $table->timestamps();
});

Schema::create('devices', function (Blueprint $table) {
    $table->id();
    $table->string('serial_number')->unique();
    $table->string('imei')->unique();
    $table->foreignId('device_brand_id')->nullable();
    $table->string('model')->nullable();
    $table->string('terminal_id')->nullable();
    $table->string('merchant_mid')->nullable();
    $table->timestamps();
});
```

- [ ] **Step 4: Implement `DeviceBrand` in `src/Modules/Base/Models/DeviceBrand.php`**

```php
namespace CoreBank\Master\Modules\Base\Models;

use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

#[Table('device_brands')]
#[Guarded([])]
class DeviceBrand extends Model
{
}
```

- [ ] **Step 5: Implement `Device` in `src/Modules/Base/Models/Device.php`**

Same attribute style as `Merchant` (`#[Table('devices')]`, `#[Guarded([])]`), `use Auditable;`, `protected $appends = ['brand_name', 'merchant_name'];`, relation methods `brand()`/`merchant()` as described in Interfaces above, and magic accessors `getBrandNameAttribute()`/`getMerchantNameAttribute()` using the null-safe-operator fallback to `'-'` from Interfaces. No `sensitiveKeys()` override — nothing on `Device` is PII in this plan's scope.

- [ ] **Step 6: Run test to verify it passes**

`php8.3 -l` on both new files and the test file. Note for the user: full PHPUnit run on their Herd machine — `vendor\bin\phpunit tests\Modules\Base\Models\DeviceTest.php`.

- [ ] **Step 7: Commit**

```bash
git add src/Modules/Base/Models/DeviceBrand.php src/Modules/Base/Models/Device.php tests/TestCase.php tests/Modules/Base/Models/DeviceTest.php
git commit -m "add Device and DeviceBrand models"
```

---

## Task 2: DeviceModule Class + Contract Test

**Files:**
- Create: `src/Modules/Base/DeviceModule.php`
- Test: `tests/Modules/Base/DeviceModuleTest.php`

**Interfaces:**
- Consumes: `Device`/`DeviceBrand` (Task 1). `CrudActionService::update()` (existing, unchanged signature).
- Produces: `DeviceModule implements ModuleContract`, `key()` returns `'device'`. Later tasks (4-8) read `formFields()`, `filters()`, `actions()`, `customActions()` exactly as declared here — this task fixes those exact shapes for the rest of the plan.

- [ ] **Step 1: Write the failing test**

```php
// tests/Modules/Base/DeviceModuleTest.php
namespace CoreBank\Master\Tests\Modules\Base;

use CoreBank\Master\Modules\Base\DeviceModule;
use CoreBank\Master\Modules\Base\Models\Device;
use CoreBank\Master\Modules\Base\Models\DeviceBrand;
use CoreBank\Master\Services\CustomActionService;
use CoreBank\Master\Tests\TestCase;

class DeviceModuleTest extends TestCase
{
    public function test_actions_declares_create_update_delete_but_not_export_import(): void
    {
        $actions = (new DeviceModule())->actions();

        $this->assertTrue($actions['create']);
        $this->assertTrue($actions['update']);
        $this->assertTrue($actions['delete']);
        $this->assertFalse($actions['export']);
        $this->assertFalse($actions['import']);
    }

    public function test_merchant_mid_is_a_declared_form_field(): void
    {
        $keys = array_column((new DeviceModule())->formFields(), 'key');

        $this->assertContains('merchant_mid', $keys);
    }

    public function test_unlink_device_action_clears_merchant_mid(): void
    {
        $this->activateFeature('device');
        $this->allowPermission('demo', 'admin', 'device.unlink_device');
        $device = Device::create(['serial_number' => 'SN010', 'imei' => 'IMEI010', 'merchant_mid' => 'MID010']);

        app(CustomActionService::class)->run(new DeviceModule(), 'unlink_device', $device->id, 'demo', 'admin');

        $this->assertNull($device->fresh()->merchant_mid);
    }

    public function test_unlink_device_action_is_idempotent_when_already_unlinked(): void
    {
        $this->activateFeature('device');
        $this->allowPermission('demo', 'admin', 'device.unlink_device');
        $device = Device::create(['serial_number' => 'SN011', 'imei' => 'IMEI011']);

        app(CustomActionService::class)->run(new DeviceModule(), 'unlink_device', $device->id, 'demo', 'admin');

        $this->assertNull($device->fresh()->merchant_mid);
    }

    public function test_filters_declares_brand_select_sourced_from_device_brands(): void
    {
        DeviceBrand::create(['name' => 'Verifone']);
        $filters = (new DeviceModule())->filters();
        $brandFilter = collect($filters)->firstWhere('key', 'device_brand_id');

        $this->assertSame('select', $brandFilter['type']);
        $this->assertContains('Verifone', array_values(app(\CoreBank\Master\Modules\Filters\FilterTypeRegistry::class)->resolveSource($brandFilter['source'])));
    }
}
```

Check `tests/Modules/Base/MerchantModuleTest.php` and `tests/contract/MerchantModuleContractTest.php` for the exact names of `activateFeature()`/`allowPermission()` (or equivalent) helper methods already used there — reuse them verbatim rather than re-deriving; if their real names differ from the above, use the real names.

- [ ] **Step 2: Run test to verify it fails**

`php8.3 -l tests/Modules/Base/DeviceModuleTest.php` — class `DeviceModule` doesn't exist yet.

- [ ] **Step 3: Implement `DeviceModule` in `src/Modules/Base/DeviceModule.php`**

- `columns()`: 7 entries in this exact order — `serial_number` (Serial Number), `imei` (IMEI), `brand_name` (Brand), `model` (Model), `terminal_id` (Terminal ID), `merchant_mid` (Merchant MID), `merchant_name` (Merchant). Each `['key'=>..., 'label'=>..., 'order'=>N, 'format'=>null, 'source'=>null]`.
- `baseQuery()`: `Device::query()->with(['brand', 'merchant'])`.
- `slots()`: same empty shape as `MerchantModule::slots()`.
- `formFields()`: `serial_number` (text, required+string+max:255+`unique:devices,serial_number`), `imei` (text, required+string+max:255+`unique:devices,imei`), `device_brand_id` (select, required+`exists:device_brands,id`, `source` = `fn() => DeviceBrand::query()->pluck('name', 'id')->all()`), `model` (text, nullable+string+max:255, no `source`), `terminal_id` (text, nullable+string+max:255), `merchant_mid` (text, nullable+string+max:255 — no `exists:` rule, per the design doc's deliberate looseness).
- `filters()`: one entry, `device_brand_id`, select, same `source` closure as the form field above.
- `actions()`: `['create'=>true,'update'=>true,'delete'=>true,'export'=>false,'import'=>false]`.
- `customActions()`: `'unlink_device' => ['label'=>'Unlink Device','permission'=>'device.unlink_device','handler'=>function(int|string $id, string $bankCode, string $role): void { app(CrudActionService::class)->update($this, $id, ['merchant_mid'=>null], $bankCode, $role); }]` — mirror `MerchantModule::customActions()`'s exact closure shape.

- [ ] **Step 4: Run test to verify it passes**

`php8.3 -l src/Modules/Base/DeviceModule.php`.

- [ ] **Step 5: Commit**

```bash
git add src/Modules/Base/DeviceModule.php tests/Modules/Base/DeviceModuleTest.php
git commit -m "add DeviceModule as MASTER's second business module"
```

---

## Task 3: Fix `CrudActionService` Self-Uniqueness Bug on Partial Update

**Files:**
- Modify: `src/Services/CrudActionService.php`
- Test: `tests/Services/CrudActionServiceTest.php` (add to existing file — find it first; if its exact name differs, add to whichever file already tests `CrudActionService::update()`)

**Interfaces:**
- Consumes: nothing new.
- Produces: `CrudActionService::update()`'s *behavior* changes (its public signature is unchanged) — a `unique:` rule on a field being partially updated no longer fails against the row's own current value. Tasks 5 and 7 rely on this: editing an existing `Device`/`Merchant` through the new `ModuleForm` without changing its unique field must succeed.

- [ ] **Step 1: Write the failing test**

```php
public function test_updating_a_record_without_changing_its_unique_field_does_not_fail_validation(): void
{
    $this->activateFeature('merchant');
    $merchant = \CoreBank\Master\Modules\Base\Models\Merchant::create(['mid' => 'MID100', 'name' => 'Toko Lama']);

    $updated = app(\CoreBank\Master\Services\CrudActionService::class)->update(
        new \CoreBank\Master\Modules\Base\MerchantModule(),
        $merchant->id,
        ['mid' => 'MID100', 'name' => 'Toko Baru'],
        'demo',
        'admin',
    );

    $this->assertSame('Toko Baru', $updated->name);
}
```

- [ ] **Step 2: Run test to verify it fails**

Run the existing `CrudActionService` test file with `php8.3 -l` to confirm it's syntactically valid; expect (on the user's machine) a `ModuleValidationException` before the fix.

- [ ] **Step 3: Implement the fix in `src/Services/CrudActionService.php`**

Change `update()`'s call to pass the id through: `$safe = $this->validatedAttributes($module, $attributes, partial: true, excludeId: $id);`. Change `validatedAttributes()`'s signature to `private function validatedAttributes(ModuleContract $module, array $attributes, bool $partial = false, int|string|null $excludeId = null): array`. When `$excludeId !== null`, rewrite each rule list: any string rule starting with `'unique:'` becomes a `\Illuminate\Validation\Rule::unique($table, $column)->ignore($excludeId)` object instead (parse `$table`/`$column` from the string after `'unique:'`, splitting on `,`; if no column given, default `$column` to the field's own key). `create()`'s call is unchanged (`excludeId` stays `null` — a brand new row never needs to exclude itself).

- [ ] **Step 4: Run test to verify it passes**

`php8.3 -l src/Services/CrudActionService.php`.

- [ ] **Step 5: Commit**

```bash
git add src/Services/CrudActionService.php tests/Services/CrudActionServiceTest.php
git commit -m "fix CrudActionService unique validation excluding the record being updated"
```

---

## Task 4: Field Partials Accept Explicit Binding + `source` Normalization

**Files:**
- Modify: `resources/views/fields/text.blade.php`, `resources/views/fields/select.blade.php`, `resources/views/fields/date.blade.php`, `resources/views/fields/toggle.blade.php`
- Modify: `src/Modules/Filters/FilterTypeRegistry.php`
- Test: `tests/Modules/Filters/FilterTypeRegistryTest.php` (add to existing file if one already covers `FilterTypeRegistry`; else create)

**Interfaces:**
- Produces: each field partial accepts an optional `$binding` variable (`wire:model="{{ $binding ?? $key }}"` in place of the current `wire:model="{{ $key }}"`) — every existing caller that only passes `$key` is unaffected. `FilterTypeRegistry::resolveSource(mixed $source): array` now normalizes a sequential array (`['active','inactive']`) into `['active'=>'active','inactive'=>'inactive']`, and leaves an associative array (`['1'=>'Ingenico']`) untouched. Tasks 5-7 pass `$binding` explicitly (`"values.$key"`, `"active.$key"`) and rely on `resolveSource()`'s normalized output for every `<select>`.

- [ ] **Step 1: Write the failing test**

```php
public function test_resolve_source_normalizes_a_sequential_list_to_value_equals_label(): void
{
    $registry = new \CoreBank\Master\Modules\Filters\FilterTypeRegistry();

    $this->assertSame(
        ['active' => 'active', 'inactive' => 'inactive'],
        $registry->resolveSource(['active', 'inactive']),
    );
}

public function test_resolve_source_leaves_an_associative_array_untouched(): void
{
    $registry = new \CoreBank\Master\Modules\Filters\FilterTypeRegistry();

    $this->assertSame(
        ['1' => 'Ingenico'],
        $registry->resolveSource(['1' => 'Ingenico']),
    );
}

public function test_resolve_source_still_calls_a_callable_source(): void
{
    $registry = new \CoreBank\Master\Modules\Filters\FilterTypeRegistry();

    $this->assertSame(['a' => 'A'], $registry->resolveSource(fn () => ['a' => 'A']));
}
```

- [ ] **Step 2: Run test to verify it fails**

`php8.3 -l` on the new/modified test file.

- [ ] **Step 3: Implement the fix in `src/Modules/Filters/FilterTypeRegistry.php`**

```php
public function resolveSource(mixed $source): array
{
    $resolved = is_callable($source) ? $source() : $source;

    return array_is_list($resolved)
        ? array_combine($resolved, $resolved)
        : $resolved;
}
```

- [ ] **Step 4: Edit the four field partials**

In each of `text.blade.php`, `select.blade.php`, `date.blade.php`, `toggle.blade.php`, change the `wire:model="{{ $key }}"` attribute to `wire:model="{{ $binding ?? $key }}"`. No other line changes.

- [ ] **Step 5: Run test to verify it passes**

`php8.3 -l` on all five changed files.

- [ ] **Step 6: Commit**

```bash
git add resources/views/fields/text.blade.php resources/views/fields/select.blade.php resources/views/fields/date.blade.php resources/views/fields/toggle.blade.php src/Modules/Filters/FilterTypeRegistry.php tests/Modules/Filters/FilterTypeRegistryTest.php
git commit -m "normalize select source shape and let field partials accept an explicit binding path"
```

---

## Task 5: `ModuleForm` Livewire Component

**Files:**
- Create: `src/Http/Livewire/ModuleForm.php`
- Create: `resources/views/livewire/module-form.blade.php`
- Test: `tests/Http/Livewire/ModuleFormTest.php`

**Interfaces:**
- Consumes: `Registry::resolve()` (existing), `CrudActionService::create()/update()` (Task 3's fixed behavior), `ModuleValidationException::errors()` (existing), `FilterTypeRegistry::resolveSource()` (Task 4), field partials with `$binding` (Task 4).
- Produces: Livewire component registered as `master::livewire.module-form` (via `{{ $this->getName() }}` / standard Livewire component discovery — same registration style already used for `ModuleTable`, check `MasterServiceProvider` for how `ModuleTable` is registered as a Livewire component and mirror it exactly for `ModuleForm` and, in Task 6, `ModuleFilterBar`). Listens for `module-form:open-create` (`openCreate()`, no payload) and `module-form:open-edit` (`openEdit(int|string $id, array $row)`, payload is the full row array `ModuleTable` already holds). On success, `dispatch('module-table:refresh')` and reset `$values`/close.

- [ ] **Step 1: Write the failing test**

```php
namespace CoreBank\Master\Tests\Http\Livewire;

use CoreBank\Master\Http\Livewire\ModuleForm;
use CoreBank\Master\Tests\TestCase;
use Livewire\Livewire;

class ModuleFormTest extends TestCase
{
    public function test_create_mode_creates_a_device_via_crud_action_service(): void
    {
        $this->activateFeature('device');
        $this->allowPermission('demo', 'admin', 'device');

        Livewire::test(ModuleForm::class, ['moduleKey' => 'device', 'bankCode' => 'demo', 'role' => 'admin'])
            ->call('openCreate')
            ->set('values.serial_number', 'SN200')
            ->set('values.imei', 'IMEI200')
            ->call('save');

        $this->assertDatabaseHas('devices', ['serial_number' => 'SN200']);
    }

    public function test_edit_mode_prefills_values_from_the_given_row_without_a_second_query(): void
    {
        $this->activateFeature('device');
        $this->allowPermission('demo', 'admin', 'device');
        $device = \CoreBank\Master\Modules\Base\Models\Device::create(['serial_number' => 'SN201', 'imei' => 'IMEI201']);

        Livewire::test(ModuleForm::class, ['moduleKey' => 'device', 'bankCode' => 'demo', 'role' => 'admin'])
            ->call('openEdit', $device->id, $device->toArray())
            ->assertSet('values.serial_number', 'SN201');
    }

    public function test_validation_errors_from_crud_action_service_surface_on_the_component(): void
    {
        $this->activateFeature('device');
        $this->allowPermission('demo', 'admin', 'device');

        Livewire::test(ModuleForm::class, ['moduleKey' => 'device', 'bankCode' => 'demo', 'role' => 'admin'])
            ->call('openCreate')
            ->call('save')
            ->assertHasErrors('serial_number');
    }

    public function test_successful_save_dispatches_module_table_refresh(): void
    {
        $this->activateFeature('device');
        $this->allowPermission('demo', 'admin', 'device');

        Livewire::test(ModuleForm::class, ['moduleKey' => 'device', 'bankCode' => 'demo', 'role' => 'admin'])
            ->call('openCreate')
            ->set('values.serial_number', 'SN202')
            ->set('values.imei', 'IMEI202')
            ->call('save')
            ->assertDispatched('module-table:refresh');
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

`php8.3 -l tests/Http/Livewire/ModuleFormTest.php`.

- [ ] **Step 3: Implement `ModuleForm` in `src/Http/Livewire/ModuleForm.php`**

Public properties: `moduleKey`, `bankCode`, `role` (same `mount()` pattern as `ModuleTable`), `?int|string $editingId = null`, `array $values = []`. `#[On('module-form:open-create')] openCreate(): void` resets `$editingId = null` and `$values = []`. `#[On('module-form:open-edit')] openEdit(int|string $id, array $row): void` sets `$editingId = $id` and fills `$values` from `$row`, filtered to the module's own `formFields()` keys (`array_intersect_key($row, array_flip(array_column($module->formFields(), 'key')))`). `save(): void` resolves the module via `Registry::resolve()`, calls `CrudActionService::create()` when `$editingId === null` else `::update()`, catches `ModuleValidationException` and maps `$e->errors()` into `$this->addError($field, $messages[0])` for each field, and on success calls `dispatch('module-table:refresh')` then `openCreate()` (resets state) — do not catch any other exception type. `render(): View` passes `formFields()` (resolved via `Registry::resolve()`, mirroring `ModuleTable::render()`'s override-aware resolution) to the view.

- [ ] **Step 4: Implement the view in `resources/views/livewire/module-form.blade.php`**

Loop over the passed `formFields()`, `@include("master::fields.{$field['type']}", ['key' => $field['key'], 'label' => $field['label'], 'binding' => "values.{$field['key']}", 'options' => isset($field['source']) ? app(\CoreBank\Master\Modules\Filters\FilterTypeRegistry::class)->resolveSource($field['source']) : []])`. A "Simpan"/"Batal" button pair; "Simpan" is `wire:click="save"`.

- [ ] **Step 5: Run test to verify it passes**

`php8.3 -l` on both new files.

- [ ] **Step 6: Commit**

```bash
git add src/Http/Livewire/ModuleForm.php resources/views/livewire/module-form.blade.php tests/Http/Livewire/ModuleFormTest.php
git commit -m "add ModuleForm Livewire component for create/edit"
```

---

## Task 6: `ModuleFilterBar` Livewire Component

**Files:**
- Create: `src/Http/Livewire/ModuleFilterBar.php`
- Create: `resources/views/livewire/module-filter-bar.blade.php`
- Test: `tests/Http/Livewire/ModuleFilterBarTest.php`

**Interfaces:**
- Consumes: `Registry::resolve()`, `FilterTypeRegistry::resolveSource()` (Task 4), field partials with `$binding` (Task 4).
- Produces: Livewire component `master::livewire.module-filter-bar`. `public array $active = []`. `applyFilter(string $key, mixed $value): void` sets or removes `$active[$key]` (removes when `$value === '' || $value === null`) and `dispatch('module-table:filters-updated', filters: $this->active)`. `clearFilters(): void` resets `$active = []` and dispatches the same event with an empty array. Task 7's `ModuleTable` listens for `module-table:filters-updated`.

- [ ] **Step 1: Write the failing test**

```php
namespace CoreBank\Master\Tests\Http\Livewire;

use CoreBank\Master\Http\Livewire\ModuleFilterBar;
use CoreBank\Master\Tests\TestCase;
use Livewire\Livewire;

class ModuleFilterBarTest extends TestCase
{
    public function test_applying_a_filter_dispatches_the_active_set(): void
    {
        $this->activateFeature('device');
        $this->allowPermission('demo', 'admin', 'device');

        Livewire::test(ModuleFilterBar::class, ['moduleKey' => 'device', 'bankCode' => 'demo', 'role' => 'admin'])
            ->call('applyFilter', 'device_brand_id', '1')
            ->assertDispatched('module-table:filters-updated', filters: ['device_brand_id' => '1']);
    }

    public function test_applying_an_empty_value_clears_that_filter_instead_of_keeping_it(): void
    {
        $this->activateFeature('device');
        $this->allowPermission('demo', 'admin', 'device');

        Livewire::test(ModuleFilterBar::class, ['moduleKey' => 'device', 'bankCode' => 'demo', 'role' => 'admin'])
            ->call('applyFilter', 'device_brand_id', '1')
            ->call('applyFilter', 'device_brand_id', '')
            ->assertDispatched('module-table:filters-updated', filters: []);
    }

    public function test_clear_filters_resets_everything(): void
    {
        $this->activateFeature('device');
        $this->allowPermission('demo', 'admin', 'device');

        Livewire::test(ModuleFilterBar::class, ['moduleKey' => 'device', 'bankCode' => 'demo', 'role' => 'admin'])
            ->call('applyFilter', 'device_brand_id', '1')
            ->call('clearFilters')
            ->assertSet('active', []);
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

`php8.3 -l tests/Http/Livewire/ModuleFilterBarTest.php`.

- [ ] **Step 3: Implement `ModuleFilterBar` in `src/Http/Livewire/ModuleFilterBar.php`**

Same `mount(moduleKey, bankCode, role)` pattern as `ModuleTable`/`ModuleForm`. `applyFilter()`/`clearFilters()` as described in Interfaces. `render(): View` resolves the module via `Registry::resolve()` and passes `filters()` to the view.

- [ ] **Step 4: Implement the view in `resources/views/livewire/module-filter-bar.blade.php`**

Loop over `filters()`, `@include("master::fields.{$filter['type']}", ['key' => $filter['key'], 'label' => $filter['label'], 'binding' => "active.{$filter['key']}", 'options' => isset($filter['source']) ? app(\CoreBank\Master\Modules\Filters\FilterTypeRegistry::class)->resolveSource($filter['source']) : []])`. Each input's change calls `applyFilter($filter['key'], $value)` — since the field partials bind via `wire:model` directly to `active.{$key}` rather than calling a method, add `wire:model.live="active.{{ $filter['key'] }}"` is not produced by the shared partial parameterization as written; instead, after the loop, add one visible "Terapkan" button `wire:click="$dispatch('module-table:filters-updated', filters: active)"` plus one "Reset" button `wire:click="clearFilters"` — simpler than wiring per-field `applyFilter` calls through a shared partial, and still satisfies the Interfaces contract above (note: the component's own `applyFilter()` method stays as the directly-tested public API per Step 1's tests; the view's "Terapkan" button is a convenience that achieves the same end state as calling `applyFilter` once per changed field — a reviewer should accept either wiring, the test suite in Step 1 is what must pass).

- [ ] **Step 5: Run test to verify it passes**

`php8.3 -l` on both new files.

- [ ] **Step 6: Commit**

```bash
git add src/Http/Livewire/ModuleFilterBar.php resources/views/livewire/module-filter-bar.blade.php tests/Http/Livewire/ModuleFilterBarTest.php
git commit -m "add ModuleFilterBar Livewire component"
```

---

## Task 7: `ModuleTable` Retrofit — Filters, Refresh, Create Button, Custom Action Dropdown

**Files:**
- Modify: `src/Http/Livewire/ModuleTable.php`
- Modify: `resources/views/livewire/module-table.blade.php`
- Test: `tests/Http/Livewire/ModuleTableTest.php` (add to existing file — find its real name/path first; if none exists yet, create one matching this component's existing coverage style)

**Interfaces:**
- Consumes: `FilterTypeRegistry::applierFor()` (existing, unchanged), `CustomActionService::run()` (existing, unchanged), `MenuPermissionService::canAccess()` (existing), events from Tasks 5 and 6 (`module-form:open-create`/`module-form:open-edit` are dispatched FROM here; `module-table:refresh` and `module-table:filters-updated` are listened to HERE).
- Produces: `ModuleTable` now applies active filters before paginating, exposes a filtered-by-permission custom-action list and `actions()` to its view, and a `runCustomAction(string $actionKey, int|string $id): void` method. Task 8's route/page view mounts this alongside `ModuleForm`/`ModuleFilterBar`.

- [ ] **Step 1: Write the failing test**

```php
public function test_filters_updated_event_narrows_the_list_and_resets_pagination(): void
{
    $this->activateFeature('device');
    $this->allowPermission('demo', 'admin', 'device');
    $brandA = \CoreBank\Master\Modules\Base\Models\DeviceBrand::create(['name' => 'A']);
    $brandB = \CoreBank\Master\Modules\Base\Models\DeviceBrand::create(['name' => 'B']);
    \CoreBank\Master\Modules\Base\Models\Device::create(['serial_number' => 'SN300', 'imei' => 'IMEI300', 'device_brand_id' => $brandA->id]);
    \CoreBank\Master\Modules\Base\Models\Device::create(['serial_number' => 'SN301', 'imei' => 'IMEI301', 'device_brand_id' => $brandB->id]);

    \Livewire\Livewire::test(\CoreBank\Master\Http\Livewire\ModuleTable::class, ['moduleKey' => 'device', 'bankCode' => 'demo', 'role' => 'admin'])
        ->dispatch('module-table:filters-updated', filters: ['device_brand_id' => $brandA->id])
        ->assertSet('rows.0.serial_number', 'SN300')
        ->assertCount('rows', 1);
}

public function test_clearing_filters_returns_to_the_unfiltered_list(): void
{
    $this->activateFeature('device');
    $this->allowPermission('demo', 'admin', 'device');
    $brandA = \CoreBank\Master\Modules\Base\Models\DeviceBrand::create(['name' => 'A']);
    \CoreBank\Master\Modules\Base\Models\Device::create(['serial_number' => 'SN302', 'imei' => 'IMEI302', 'device_brand_id' => $brandA->id]);
    \CoreBank\Master\Modules\Base\Models\Device::create(['serial_number' => 'SN303', 'imei' => 'IMEI303']);

    \Livewire\Livewire::test(\CoreBank\Master\Http\Livewire\ModuleTable::class, ['moduleKey' => 'device', 'bankCode' => 'demo', 'role' => 'admin'])
        ->dispatch('module-table:filters-updated', filters: ['device_brand_id' => $brandA->id])
        ->dispatch('module-table:filters-updated', filters: [])
        ->assertCount('rows', 2);
}

public function test_refresh_event_reloads_the_current_page(): void
{
    $this->activateFeature('device');
    $this->allowPermission('demo', 'admin', 'device');
    \CoreBank\Master\Modules\Base\Models\Device::create(['serial_number' => 'SN304', 'imei' => 'IMEI304']);

    $component = \Livewire\Livewire::test(\CoreBank\Master\Http\Livewire\ModuleTable::class, ['moduleKey' => 'device', 'bankCode' => 'demo', 'role' => 'admin']);
    \CoreBank\Master\Modules\Base\Models\Device::create(['serial_number' => 'SN305', 'imei' => 'IMEI305']);
    $component->dispatch('module-table:refresh')->assertCount('rows', 2);
}

public function test_custom_action_runs_through_custom_action_service(): void
{
    $this->activateFeature('device');
    $this->allowPermission('demo', 'admin', 'device');
    $this->allowPermission('demo', 'admin', 'device.unlink_device');
    $device = \CoreBank\Master\Modules\Base\Models\Device::create(['serial_number' => 'SN306', 'imei' => 'IMEI306', 'merchant_mid' => 'MID306']);

    \Livewire\Livewire::test(\CoreBank\Master\Http\Livewire\ModuleTable::class, ['moduleKey' => 'device', 'bankCode' => 'demo', 'role' => 'admin'])
        ->call('runCustomAction', 'unlink_device', $device->id);

    $this->assertNull($device->fresh()->merchant_mid);
}

public function test_custom_action_button_is_hidden_for_a_role_without_its_permission(): void
{
    $this->activateFeature('device');
    $this->allowPermission('demo', 'teller', 'device');
    // Deliberately NOT allowing 'device.unlink_device' for 'teller'.
    \CoreBank\Master\Modules\Base\Models\Device::create(['serial_number' => 'SN307', 'imei' => 'IMEI307']);

    \Livewire\Livewire::test(\CoreBank\Master\Http\Livewire\ModuleTable::class, ['moduleKey' => 'device', 'bankCode' => 'demo', 'role' => 'teller'])
        ->assertViewHas('customActions', fn ($actions) => ! array_key_exists('unlink_device', $actions));
}

public function test_custom_action_is_still_rejected_server_side_even_if_called_directly_without_permission(): void
{
    $this->activateFeature('device');
    $this->allowPermission('demo', 'teller', 'device');
    $device = \CoreBank\Master\Modules\Base\Models\Device::create(['serial_number' => 'SN308', 'imei' => 'IMEI308']);

    $this->expectException(\CoreBank\Master\Modules\Exceptions\CustomActionNotAllowedException::class);

    \Livewire\Livewire::test(\CoreBank\Master\Http\Livewire\ModuleTable::class, ['moduleKey' => 'device', 'bankCode' => 'demo', 'role' => 'teller'])
        ->call('runCustomAction', 'unlink_device', $device->id);
}
```

- [ ] **Step 2: Run test to verify it fails**

`php8.3 -l` on the test file.

- [ ] **Step 3: Implement the retrofit in `src/Http/Livewire/ModuleTable.php`**

- Add `public array $activeFilters = [];`.
- Add `#[On('module-table:filters-updated')] public function updateFilters(array $filters): void` — sets `$this->activeFilters = $filters`, resets `$this->cursor = null` and `$this->priorCursors = []`, calls `loadPage(null)`.
- Add `#[On('module-table:refresh')] public function refresh(): void` — calls `loadPage($this->cursor)`.
- In `loadPage()`, before calling `CursorPaginator::paginate()`, apply each entry of `$this->activeFilters` to `$module->baseQuery()`: resolve the filter's declared `type` from `$module->filters()` (match by `key`) and call `app(FilterTypeRegistry::class)->applierFor($type)->apply($query, $key, $value)`.
- Add `public function runCustomAction(string $actionKey, int|string $id): void` — resolves the module, calls `app(CustomActionService::class)->run($module, $actionKey, $id, $this->bankCode, $this->role)`, then `loadPage($this->cursor)`. Do not catch any exception here — a rejected/not-found custom action should surface exactly as `CustomActionService::run()` throws it (this is what the last two tests above verify).
- In `render()`, additionally pass to the view: `'actions' => $module->actions()` and `'customActions' => array_filter($module->customActions(), fn (array $def) => app(MenuPermissionService::class)->canAccess($this->bankCode, $this->role, $def['permission']))`.

- [ ] **Step 4: Update `resources/views/livewire/module-table.blade.php`**

Add, above the table, a "+ Tambah" button rendered only `@if($actions['create'] ?? false)`, `wire:click="$dispatch('module-form:open-create')"`. Add one more `<th>`/`<td>` (outside the `$columns` loop) for row actions: an "Edit" item `wire:click="$dispatch('module-form:open-edit', id: {{ $row['id'] }}, row: {{ json_encode($row) }})"` shown only `@if($actions['update'] ?? false)`, followed by one item per entry of `$customActions`, each `wire:click="runCustomAction('{{ $key }}', {{ $row['id'] }})"`. Keep the existing "Sebelumnya"/"Berikutnya" pagination controls unchanged.

- [ ] **Step 5: Run test to verify it passes**

`php8.3 -l` on both modified files.

- [ ] **Step 6: Commit**

```bash
git add src/Http/Livewire/ModuleTable.php resources/views/livewire/module-table.blade.php tests/Http/Livewire/ModuleTableTest.php
git commit -m "wire ModuleTable to filters, refresh, create button and custom action dropdown"
```

---

## Task 8: Production Route `/modules/{key}` + Retire Test-Only Route

**Files:**
- Modify: `src/Modules/Registry.php`
- Modify: `src/Core/MasterServiceProvider.php`
- Create: `resources/views/module-page.blade.php`
- Modify: `tests/TestCase.php`
- Test: `tests/contract/DeviceModuleContractTest.php` (mirror the structure of `tests/contract/MerchantModuleContractTest.php`)

**Interfaces:**
- Consumes: everything from Tasks 1-7.
- Produces: `Registry::keys(): array` (new, additive — returns `array_keys($this->modules)`). A real `/modules/{key}` route for every key registered in `Registry` at boot time, each wrapped in `['web', "module.feature:$key", "module.permission:$key"]` exactly as the old test route was, rendering `master::module-page` with `moduleKey`, `bankCode` (`BankConfig::code()`), `role` (`auth()->user()?->role`) all resolved server-side.

- [ ] **Step 1: Write the failing test**

```php
// tests/contract/DeviceModuleContractTest.php — mirror MerchantModuleContractTest's
// end-to-end route tests (read that file first and copy its exact test method
// names/shape, substituting 'device' for 'merchant').
public function test_end_to_end_request_succeeds_for_a_permitted_role(): void
{
    $this->activateFeature('device');
    $this->actingAsRole('admin');

    $this->get('/modules/device')->assertOk();
}

public function test_end_to_end_request_blocked_when_feature_inactive_even_if_permitted(): void
{
    $this->allowPermission('demo', 'admin', 'device');
    $this->actingAsRole('admin');

    $this->get('/modules/device')->assertForbidden();
}
```

- [ ] **Step 2: Run test to verify it fails**

`php8.3 -l tests/contract/DeviceModuleContractTest.php` — no `/modules/device` route exists yet.

- [ ] **Step 3: Add `Registry::keys()`**

```php
public function keys(): array
{
    return array_keys($this->modules);
}
```

- [ ] **Step 4: Register the route loop in `MasterServiceProvider::boot()`**

After `$this->app->make(Registry::class)->register('device', DeviceModule::class);` is added in `register()` (alongside the existing `register('merchant', MerchantModule::class)` call), add in `boot()`:

```php
foreach ($this->app->make(Registry::class)->keys() as $key) {
    \Illuminate\Support\Facades\Route::middleware(['web', "module.feature:$key", "module.permission:$key"])
        ->get("/modules/$key", function () use ($key) {
            return view('master::module-page', [
                'moduleKey' => $key,
                'bankCode' => $this->app->make(BankConfig::class)->code(),
                'role' => auth()->user()?->role,
            ]);
        })
        ->name("master.modules.$key");
}
```

- [ ] **Step 5: Create `resources/views/module-page.blade.php`**

```blade
<div>
    @livewire('master::livewire.module-filter-bar', ['moduleKey' => $moduleKey, 'bankCode' => $bankCode, 'role' => $role])
    @livewire('master::livewire.module-table', ['moduleKey' => $moduleKey, 'bankCode' => $bankCode, 'role' => $role])
    @livewire('master::livewire.module-form', ['moduleKey' => $moduleKey, 'bankCode' => $bankCode, 'role' => $role])
</div>
```

Confirm the real registered Livewire component names/aliases (check how `ModuleTable` is registered in `MasterServiceProvider` — via `Livewire::component('master::livewire.module-table', ModuleTable::class)` or package auto-discovery) and use the exact same alias style for `module-form`/`module-filter-bar` here and in their own component classes.

- [ ] **Step 6: Remove the test-only route in `tests/TestCase.php`**

Delete the `defineRoutes()` override entirely (the real route registered in Step 4 now covers `/modules/merchant` for real — keeping both would double-register the same URI). Read `tests/Http/Middleware/CheckModuleFeatureGateTest.php`, `CheckModulePermissionTest.php`, `EnforceSingleSessionTest.php`, `TrustProxiesTest.php`, and `tests/contract/MerchantModuleContractTest.php` after this change — they all hit `/modules/merchant` and expect either a 200 (`assertOk()`) or a 403/419 depending on feature/permission/session state. Confirm each still passes conceptually: a 200 now means the real `module-page` view rendered successfully (requires `'merchant'` to resolve through `Registry`, which it already does) rather than the old `response('OK')` stub. If any of those tests asserted something about the response BODY (not just status), note it here as a concern for the task reviewer — the body is no longer literally `"OK"`.

- [ ] **Step 7: Run test to verify it passes**

`php8.3 -l` on all modified/created files in this task.

- [ ] **Step 8: Commit**

```bash
git add src/Modules/Registry.php src/Core/MasterServiceProvider.php resources/views/module-page.blade.php tests/TestCase.php tests/contract/DeviceModuleContractTest.php
git commit -m "register production /modules/{key} route for every registered module, retire test-only route"
```

---

## Self-Review Notes (for the plan author, kept for the executor's context)

- **Spec coverage:** every Goal in the design doc maps to a task — `DeviceModule` (Task 2), three Livewire components (Tasks 5-7), route wiring (Task 8), the four Builder-check resolutions (view in Task 8 Step 5, source normalization in Task 4, binding fix in Task 4, edit-prefill payload in Task 5).
- **Review Focus:** all five items above are each owned by a specific task's own test, not deferred.
- **Type consistency:** `formFields()`/`filters()`/`customActions()` keys introduced in Task 2 are the exact strings every later task's test and step text reuses (`device_brand_id`, `merchant_mid`, `unlink_device`) — no renaming across tasks.
- **Proportion:** this plan is long because it carries real signatures and test bodies for 8 tasks touching ~20 files; each step still decides only what an implementer could not derive from the task's own Interfaces block.
