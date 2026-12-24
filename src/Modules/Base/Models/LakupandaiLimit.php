<?php

namespace CoreBank\Master\Modules\Base\Models;

use CoreBank\Master\Support\Auditable;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

#[Table('reff_lakupandai_limit')]
#[Guarded([])]
class LakupandaiLimit extends Model
{
    use Auditable;
}
