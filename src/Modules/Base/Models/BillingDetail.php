<?php

namespace CoreBank\Master\Modules\Base\Models;

use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Attributes\Table;
use CoreBank\Master\Support\Auditable;
use Illuminate\Database\Eloquent\Model;

/**
 * Padanan dari billing_detail di project lama — rincian tagihan pasar
 * (self-assessment petak/luas toko, tunggakan, denda, alasan pemutihan).
 */
#[Table('billing_detail')]
#[Guarded([])]
class BillingDetail extends Model
{
    use Auditable;
}
