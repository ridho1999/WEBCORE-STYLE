<?php

namespace CoreBank\Master\Modules\Base\Models;

use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Padanan dari reff_general di project lama — katalog kategori retribusi.
 * type_retribusi membedakan 'common' (retribusi umum) vs 'noncommon'
 * (retribusi hewan/ternak).
 */
#[Table('reff_general')]
#[Guarded([])]
class ReffGeneral extends Model
{
    protected $primaryKey = 'general_id';

    public $incrementing = false;

    protected $keyType = 'integer';
}
