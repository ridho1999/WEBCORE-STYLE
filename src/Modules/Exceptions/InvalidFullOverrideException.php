<?php

namespace CoreBank\Master\Modules\Exceptions;

use RuntimeException;

final class InvalidFullOverrideException extends RuntimeException
{
    public static function forClass(string $moduleKey, string $class): self
    {
        return new self("Full override class [{$class}] for module [{$moduleKey}] does not implement ModuleContract.");
    }
}
