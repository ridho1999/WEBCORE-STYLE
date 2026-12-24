<?php

namespace CoreBank\Master\Modules\Base\Models;

use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Padanan dari reff_general_type di project lama — katalog jenis/tipe
 * retribusi di bawah satu kategori reff_general.
 */
#[Table('reff_general_type')]
#[Guarded([])]
class ReffGeneralType extends Model
{
    protected $primaryKey = 'general_type_id';

    public $incrementing = false;

    protected $keyType = 'integer';
}
