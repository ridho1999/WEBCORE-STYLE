<?php

namespace CoreBank\Master\Modules\Filters;

use CoreBank\Master\Modules\Filters\Appliers\DateRangeFilterApplier;
use CoreBank\Master\Modules\Filters\Appliers\SelectFilterApplier;
use CoreBank\Master\Modules\Filters\Appliers\TextFilterApplier;
use CoreBank\Master\Modules\Filters\Contracts\FilterApplierContract;
use CoreBank\Master\Modules\Filters\Exceptions\UnknownFilterTypeException;

class FilterTypeRegistry
{
    private const APPLIERS = [
        'text' => TextFilterApplier::class,
        'select' => SelectFilterApplier::class,
        'date_range' => DateRangeFilterApplier::class,
    ];

    public function applierFor(string $type): FilterApplierContract
    {
        if (! isset(self::APPLIERS[$type])) {
            throw UnknownFilterTypeException::forType($type);
        }

        $class = self::APPLIERS[$type];

        return new $class();
    }

    public function resolveSource(mixed $source): array
    {
        return is_callable($source) ? $source() : $source;
    }
}
