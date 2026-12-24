<?php

namespace CoreBank\Master\Modules\Base\Models;

use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Padanan dari reff_transaction_status — kamus deskripsi status transaksi.
 */
#[Table('reff_transaction_status')]
#[Guarded([])]
class ReffTransactionStatus extends Model
{
    protected $primaryKey = 'transaction_status_id';

    public $incrementing = false;

    protected $keyType = 'int';
}
