<?php

namespace CoreBank\Master\Modules\Base\Models;

use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Padanan dari reff_bank — katalog bank tujuan transfer.
 */
#[Table('reff_bank')]
#[Guarded([])]
class ReffBank extends Model
{
    protected $primaryKey = 'bank_code';

    protected $keyType = 'string';

    public $incrementing = false;
}
