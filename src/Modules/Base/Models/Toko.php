<?php

namespace CoreBank\Master\Modules\Base\Models;

use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Attributes\Table;
use CoreBank\Master\Support\Auditable;
use Illuminate\Database\Eloquent\Model;

/**
 * Padanan dari toko di project lama — petak/kios di dalam sebuah pasar.
 */
#[Table('toko')]
#[Guarded([])]
class Toko extends Model
{
    use Auditable;
}
