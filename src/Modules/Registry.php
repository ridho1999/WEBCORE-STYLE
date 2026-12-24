<?php

namespace CoreBank\Master\Modules;

use CoreBank\Master\Modules\Contracts\ModuleContract;
use CoreBank\Master\Modules\Exceptions\ModuleNotFoundException;
use CoreBank\Master\Modules\Support\ColumnOverrideResolver;
use CoreBank\Master\Modules\Support\FullOverrideResolver;
use CoreBank\Master\Modules\Support\OverrideLocator;
use CoreBank\Master\Modules\Support\QueryOverrideResolver;
use CoreBank\Master\Modules\Support\ResolvedModule;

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

    /**
     * @return array<int, string>
     */
    public function keys(): array
    {
        return array_keys($this->modules);
    }

    public function isAccessible(string $key, FeatureGate $gate): bool
    {
        return $this->has($key) && $gate->isActive($key);
    }

    public function resolveBase(string $key): ModuleContract
    {
        if (! $this->has($key)) {
            throw ModuleNotFoundException::forKey($key);
        }

        $class = $this->modules[$key];

        return new $class();
    }

    public function resolve(string $key, OverrideLocator $overrides): ModuleContract
    {
        $fullOverrideClass = $overrides->fullOverrideClassFor($key);

        if ($fullOverrideClass !== null) {
            return (new FullOverrideResolver())->resolve($key, $fullOverrideClass);
        }

        $base = $this->resolveBase($key);

        $columns = (new ColumnOverrideResolver())->resolve($base->columns(), $overrides->columnOverridesFor($key));
        $query = (new QueryOverrideResolver())->resolve($base->baseQuery(), $overrides->queryOverrideFor($key));

        return new ResolvedModule(
            $key,
            $columns,
            $query,
            $base->slots(),
            $base->formFields(),
            $base->filters(),
            $base->actions(),
            $base->customActions(),
        );
    }
}
