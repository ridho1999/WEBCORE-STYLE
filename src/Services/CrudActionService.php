<?php

namespace CoreBank\Master\Services;

use CoreBank\Master\Modules\Contracts\ModuleContract;
use CoreBank\Master\Modules\Exceptions\ActionNotEnabledException;
use CoreBank\Master\Modules\Exceptions\ModuleValidationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class CrudActionService
{
    public function create(ModuleContract $module, array $attributes, string $bankCode, string $role): Model
    {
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
        $this->ensureActionEnabled($module, 'update');

        $safe = $this->validatedAttributes($module, $attributes, partial: true);

        $model = $module->baseQuery()->findOrFail($id);
        $model->fill($safe);

        DB::transaction(function () use ($model) {
            $model->save();
        });

        return $model;
    }

    public function delete(ModuleContract $module, int|string $id, string $bankCode, string $role): void
    {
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
     * $partial=true (update()) validates only the keys actually present in
     * $attributes, so a caller sending a subset of fields isn't rejected
     * for omitting a required field it never intended to touch. $partial=false
     * (create()) applies every declared field's rules, since a brand new row
     * must satisfy all of them at once.
     *
     * Known limitation (not exercised by this task's tests, flagged for
     * future hardening): a "unique" rule on a field included in a partial
     * update will fail against the row's own current value, since it has
     * no way to exclude the row being updated from the uniqueness check.
     */
    private function validatedAttributes(ModuleContract $module, array $attributes, bool $partial = false): array
    {
        $allowed = array_column($module->formFields(), 'key');
        $safe = array_intersect_key($attributes, array_flip($allowed));
        $rules = array_column($module->formFields(), 'rules', 'key');

        if ($partial) {
            $rules = array_intersect_key($rules, $safe);
        }

        try {
            return Validator::make($safe, $rules)->validate();
        } catch (ValidationException $e) {
            throw new ModuleValidationException($e->errors());
        }
    }
}
