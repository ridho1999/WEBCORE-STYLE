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

    /**
     * Normalisasi ke value=>label supaya resources/views/fields/select.blade.php
     * (yang mengasumsikan $options berbentuk itu) bekerja untuk KEDUA bentuk
     * source yang dipakai modul: list sekuensial (mis. MerchantModule's
     * ['active','inactive']) dinormalisasi jadi value==label; array asosiatif
     * (mis. DeviceModule's DeviceBrand::pluck('name','id'), sudah id=>label)
     * dibiarkan apa adanya.
     */
    public function resolveSource(mixed $source): array
    {
        $resolved = is_callable($source) ? $source() : $source;

        return array_is_list($resolved) ? array_combine($resolved, $resolved) : $resolved;
    }
}
