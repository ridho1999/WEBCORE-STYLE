<?php

namespace CoreBank\Master\Modules\Filters\Appliers;

use CoreBank\Master\Modules\Filters\Contracts\FilterApplierContract;
use Illuminate\Database\Eloquent\Builder;

class SelectFilterApplier implements FilterApplierContract
{
    public function apply(Builder $query, string $column, mixed $value): Builder
    {
        return $query->where($column, $value);
    }
}
