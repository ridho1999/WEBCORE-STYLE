<?php

namespace CoreBank\Master\Modules;

use CoreBank\Master\Modules\Contracts\ModuleContract;
use CoreBank\Master\Modules\Exceptions\ModuleNotFoundException;

class Registry
{
    /**
     * @var array<string, class-string<ModuleContract>>
     */
    private array $modules = [];

    public function register(string $key, string $moduleClass): void
    {
        $this->modules[$key] = $moduleClass;
    }

    public function has(string $key): bool
    {
        return isset($this->modules[$key]);
    }

    public function resolveBase(string $key): ModuleContract
    {
        if (! $this->has($key)) {
            throw ModuleNotFoundException::forKey($key);
        }

        $class = $this->modules[$key];

        return new $class();
    }
}
