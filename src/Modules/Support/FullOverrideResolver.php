<?php

namespace CoreBank\Master\Modules\Support;

use CoreBank\Master\Modules\Contracts\ModuleContract;
use CoreBank\Master\Modules\Exceptions\InvalidFullOverrideException;

class FullOverrideResolver
{
    public function resolve(string $moduleKey, string $overrideClass): ModuleContract
    {
        if (! is_subclass_of($overrideClass, ModuleContract::class)
            && ! in_array(ModuleContract::class, class_implements($overrideClass) ?: [], true)) {
            throw InvalidFullOverrideException::forClass($moduleKey, $overrideClass);
        }

        return new $overrideClass();
    }
}
