<?php

namespace CoreBank\Master\Modules\Filters\Exceptions;

use RuntimeException;

final class UnknownFilterTypeException extends RuntimeException
{
    public static function forType(string $type): self
    {
        return new self("Filter type [{$type}] is not registered.");
    }
}
