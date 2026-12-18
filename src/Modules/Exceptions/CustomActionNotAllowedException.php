<?php

namespace CoreBank\Master\Modules\Exceptions;

use RuntimeException;

final class CustomActionNotAllowedException extends RuntimeException
{
    public static function forAction(string $actionKey, string $moduleKey): self
    {
        return new self("Custom action [{$actionKey}] is not allowed for module [{$moduleKey}].");
    }
}
