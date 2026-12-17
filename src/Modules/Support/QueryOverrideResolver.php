<?php

namespace CoreBank\Master\Modules\Support;

use Closure;
use Illuminate\Database\Eloquent\Builder;

class QueryOverrideResolver
{
    public function resolve(Builder $baseQuery, ?Closure $override): Builder
    {
        return $override === null ? $baseQuery : $override($baseQuery);
    }
}
