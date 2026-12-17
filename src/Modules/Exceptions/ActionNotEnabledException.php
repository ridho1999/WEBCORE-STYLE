<?php

namespace CoreBank\Master\Modules\Exceptions;

use RuntimeException;

final class ActionNotEnabledException extends RuntimeException
{
    public static function forAction(string $action, string $moduleKey): self
    {
        return new self("Action [{$action}] is not enabled for module [{$moduleKey}].");
    }
}
