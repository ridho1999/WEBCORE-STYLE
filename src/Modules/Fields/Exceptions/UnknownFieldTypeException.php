<?php

namespace CoreBank\Master\Modules\Fields\Exceptions;

use RuntimeException;

final class UnknownFieldTypeException extends RuntimeException
{
    public static function forType(string $type): self
    {
        return new self("Field type [{$type}] is not registered.");
    }
}
