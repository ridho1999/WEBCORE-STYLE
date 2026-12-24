<?php

namespace CoreBank\Master\Modules\Base\Models;

use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Padanan dari reff_park_type di project lama — katalog jenis parkir.
 */
#[Table('reff_park_type')]
#[Guarded([])]
class ReffParkType extends Model
{
    protected $primaryKey = 'park_type_id';

    public $incrementing = false;

    protected $keyType = 'integer';
}
