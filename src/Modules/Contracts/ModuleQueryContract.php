<?php

namespace CoreBank\Master\Modules\Contracts;

use Illuminate\Database\Eloquent\Builder;

interface ModuleQueryContract
{
    public function baseQuery(): Builder;
}
