<?php

namespace CoreBank\Master\Modules\Exceptions;

use RuntimeException;

final class ModuleNotFoundException extends RuntimeException
{
    public static function forKey(string $key): self
    {
        return new self("Module [{$key}] is not registered.");
    }
}
