<?php

namespace CoreBank\Master\Services;

use CoreBank\Master\Modules\Contracts\ModuleContract;
use CoreBank\Master\Modules\Exceptions\ActionNotEnabledException;
use CoreBank\Master\Modules\Exceptions\ModuleValidationException;
use Illuminate\Database\Eloquent\Model;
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
        $model->save();

        return $model;
    }

    public function update(ModuleContract $module, int|string $id, array $attributes, string $bankCode, string $role): Model
    {
        $this->ensureActionEnabled($module, 'update');

        $safe = $this->validatedAttributes($module, $attributes);

        $model = $module->baseQuery()->findOrFail($id);
        $model->fill($safe);
        $model->save();

        return $model;
    }

    public function delete(ModuleContract $module, int|string $id, string $bankCode, string $role): void
    {
        $this->ensureActionEnabled($module, 'delete');

        $model = $module->baseQuery()->findOrFail($id);
        $model->delete();
    }

    private function ensureActionEnabled(ModuleContract $module, string $action): void
    {
        if (! ($module->actions()[$action] ?? false)) {
            throw ActionNotEnabledException::forAction($action, $module->key());
        }
    }

    private function validatedAttributes(ModuleContract $module, array $attributes): array
    {
        $allowed = array_column($module->formFields(), 'key');
        $safe = array_intersect_key($attributes, array_flip($allowed));
        $rules = array_column($module->formFields(), 'rules', 'key');

        try {
            return Validator::make($safe, $rules)->validate();
        } catch (ValidationException $e) {
            throw new ModuleValidationException($e->errors());
        }
    }
}
