<?php

namespace CoreBank\Master\Modules\Fields;

use CoreBank\Master\Modules\Fields\Exceptions\UnknownFieldTypeException;

class FieldTypeRegistry
{
    private const KNOWN_TYPES = ['text', 'select', 'date', 'toggle'];

    public function viewFor(string $type): string
    {
        if (! in_array($type, self::KNOWN_TYPES, true)) {
            throw UnknownFieldTypeException::forType($type);
        }

        return "master::fields.{$type}";
    }

    public function resolveSource(mixed $source): array
    {
        return is_callable($source) ? $source() : $source;
    }
}
