<?php

namespace CoreBank\Master\Modules\Exceptions;

use RuntimeException;

final class CustomActionNotFoundException extends RuntimeException
{
    public static function forKey(string $actionKey, string $moduleKey): self
    {
        return new self("Custom action [{$actionKey}] is not defined for module [{$moduleKey}].");
    }
}
