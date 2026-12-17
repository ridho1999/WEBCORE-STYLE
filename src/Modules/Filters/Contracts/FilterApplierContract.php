<?php

namespace CoreBank\Master\Modules\Filters\Contracts;

use Illuminate\Database\Eloquent\Builder;

interface FilterApplierContract
{
    public function apply(Builder $query, string $column, mixed $value): Builder;
}
