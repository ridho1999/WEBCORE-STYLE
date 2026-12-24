<?php

namespace CoreBank\Master\Modules\Base\Models;

use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Padanan dari reff_payment_type di project lama — katalog tipe pembayaran
 * (1=tunai, 2=debit, 4=qris, 8=kredit).
 */
#[Table('reff_payment_type')]
#[Guarded([])]
class ReffPaymentType extends Model
{
    protected $primaryKey = 'payment_type_id';

    public $incrementing = false;

    protected $keyType = 'integer';
}
