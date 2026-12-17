<?php

namespace CoreBank\Master\Modules\Support;

use Closure;

class OverrideLocator
{
    public function __construct(private readonly string $overridesPath) {}

    public function fullOverrideClassFor(string $moduleKey): ?string
    {
        $path = "{$this->overridesPath}/modules/{$moduleKey}.php";

        return file_exists($path) ? require $path : null;
    }

    /**
     * @return array{add?:array,remove?:array<int,string>,reorder?:array<int,string>,relabel?:array<string,string>}
     */
    public function columnOverridesFor(string $moduleKey): array
    {
        $path = "{$this->overridesPath}/columns/{$moduleKey}.php";

        return file_exists($path) ? require $path : [];
    }

    public function queryOverrideFor(string $moduleKey): ?Closure
    {
        $path = "{$this->overridesPath}/queries/{$moduleKey}.php";

        return file_exists($path) ? require $path : null;
    }
}
