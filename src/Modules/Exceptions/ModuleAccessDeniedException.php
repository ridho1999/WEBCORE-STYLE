<?php

namespace CoreBank\Master\Modules\Exceptions;

use RuntimeException;

final class ModuleAccessDeniedException extends RuntimeException
{
    public static function forReason(string $moduleKey, string $reason): self
    {
        return new self("Access to module [{$moduleKey}] denied: {$reason}.");
    }
}
