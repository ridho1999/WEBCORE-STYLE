<?php

namespace CoreBank\Master\Services;

use CoreBank\Master\Modules\Contracts\ModuleContract;
use CoreBank\Master\Modules\Exceptions\ActionNotEnabledException;
use CoreBank\Master\Modules\Exceptions\ModuleAccessDeniedException;
use CoreBank\Master\Modules\Exceptions\ModuleValidationException;
use CoreBank\Master\Modules\FeatureGate;
use CoreBank\Master\Modules\Registry;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CrudActionService
{
    public function create(ModuleContract $module, array $attributes, string $bankCode, string $role): Model
    {
        $this->ensureAccessible($module, $bankCode, $role);
        $this->ensureActionEnabled($module, 'create');

        $safe = $this->validatedAttributes($module, $attributes);

        $model = $module->baseQuery()->getModel()->newInstance();
        $model->fill($safe);

        // Retrofit (Task 10): save() memicu event Eloquent 'created', yang lewat
        // trait Auditable menulis baris audit_logs DI DALAM transaction yang sama.
        // Kalau penulisan audit gagal (disk penuh, dsb.), seluruh operasi —
        // termasuk baris data bisnis ini — ikut rollback, bukan best-effort.
        DB::transaction(function () use ($model) {
            $model->save();
        });

        return $model;
    }

    public function update(ModuleContract $module, int|string $id, array $attributes, string $bankCode, string $role): Model
    {
        $this->ensureAccessible($module, $bankCode, $role);
        $this->ensureActionEnabled($module, 'update');

        $safe = $this->validatedAttributes($module, $attributes, partial: true, excludeId: $id);

        $model = $module->baseQuery()->findOrFail($id);
        $model->fill($safe);

        DB::transaction(function () use ($model) {
            $model->save();
        });

        return $model;
    }

    public function delete(ModuleContract $module, int|string $id, string $bankCode, string $role): void
    {
        $this->ensureAccessible($module, $bankCode, $role);
        $this->ensureActionEnabled($module, 'delete');

        $model = $module->baseQuery()->findOrFail($id);

        DB::transaction(function () use ($model) {
            $model->delete();
        });
    }

    private function ensureActionEnabled(ModuleContract $module, string $action): void
    {
        if (! ($module->actions()[$action] ?? false)) {
            throw ActionNotEnabledException::forAction($action, $module->key());
        }
    }

    /**
     * Retrofit (Task 12): defense in depth — middleware (Task 9/12) dan
     * ModuleTable::mount() (Task 12) menolak akses SEBELUM request sampai ke
     * sini, tapi itu benar hanya untuk jalur UI yang ada sekarang. Dipanggil
     * SEBELUM ensureActionEnabled() supaya pemanggil lain (command artisan,
     * queued job, komponen Livewire lain, endpoint baru) tidak bisa menulis
     * data lewat service ini begitu saja tanpa melewati pengecekan yang sama.
     */
    private function ensureAccessible(ModuleContract $module, string $bankCode, string $role): void
    {
        if (! app(Registry::class)->isAccessible($module->key(), app(FeatureGate::class))) {
            $this->denyAccess($module, $bankCode, $role, 'feature_inactive');
        }

        if (! app(MenuPermissionService::class)->canAccess($bankCode, $role, $module->key())) {
            $this->denyAccess($module, $bankCode, $role, 'permission_denied');
        }
    }

    private function denyAccess(ModuleContract $module, string $bankCode, string $role, string $reason): void
    {
        app(AuditService::class)->record(
            'access_denied',
            'module',
            $module->key(),
            [],
            ['reason' => $reason, 'bank_code' => $bankCode, 'role' => $role],
            auth()->id() !== null ? (string) auth()->id() : null,
        );

        throw ModuleAccessDeniedException::forReason($module->key(), $reason);
    }

    /**
     * $partial=true (update()) validates only the keys actually present in
     * $attributes, so a caller sending a subset of fields isn't rejected
     * for omitting a required field it never intended to touch. $partial=false
     * (create()) applies every declared field's rules, since a brand new row
     * must satisfy all of them at once.
     *
     * $excludeId: fix for the limitation this docblock used to flag as known
     * but untested ("a unique rule on a field in a partial update will fail
     * against the row's own current value") — it stayed untested until a
     * real UI (ModuleForm, plan 2026-12-24) finally edited an existing row
     * without changing its unique field. update() passes the row's own id
     * here; create() never does (a brand new row has nothing to exclude).
     * When set, every 'unique:...' string rule is rewritten into a
     * Rule::unique(...)->ignore($excludeId) object instead, so a field kept
     * at its own current value never fails against itself.
     */
    private function validatedAttributes(ModuleContract $module, array $attributes, bool $partial = false, int|string|null $excludeId = null): array
    {
        $allowed = array_column($module->formFields(), 'key');
        $safe = array_intersect_key($attributes, array_flip($allowed));
        $rules = array_column($module->formFields(), 'rules', 'key');

        if ($partial) {
            $rules = array_intersect_key($rules, $safe);
        }

        if ($excludeId !== null) {
            $idColumn = $module->baseQuery()->getModel()->getKeyName();

            foreach ($rules as $field => $ruleList) {
                $rules[$field] = array_map(
                    fn ($rule) => $this->ignoreCurrentRowOnUniqueRule($rule, $field, $excludeId, $idColumn),
                    $ruleList,
                );
            }
        }

        try {
            return Validator::make($safe, $rules)->validate();
        } catch (ValidationException $e) {
            throw new ModuleValidationException($e->errors());
        }
    }

    /**
     * $idColumn: the module's actual primary key column (Model::getKeyName()),
     * passed through to ->ignore() explicitly. Rule::unique(...)->ignore($id)
     * defaults its own "which column holds $id" to the literal string 'id'
     * when $id isn't an Eloquent Model instance (see vendor Unique::ignore()) —
     * correct by coincidence for every module whose model's primary key really
     * is a column named 'id', but wrong for a model with a manual, differently
     * named key (e.g. BankModule's ReffBank, keyed on bank_code): the ignore
     * clause would reference a column that table doesn't have at all.
     */
    private function ignoreCurrentRowOnUniqueRule(mixed $rule, string $field, int|string $excludeId, string $idColumn = 'id'): mixed
    {
        if (! is_string($rule) || ! str_starts_with($rule, 'unique:')) {
            return $rule;
        }

        [$table, $column] = array_pad(explode(',', substr($rule, strlen('unique:')), 2), 2, null);

        return Rule::unique($table, $column ?? $field)->ignore($excludeId, $idColumn);
    }
}
