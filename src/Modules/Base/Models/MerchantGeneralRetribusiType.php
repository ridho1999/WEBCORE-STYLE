<?php

namespace CoreBank\Master\Modules\Base\Models;

use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Attributes\Table;
use CoreBank\Master\Support\Auditable;
use Illuminate\Database\Eloquent\Model;

/**
 * Padanan dari merchant_general_retribusi_type di project lama —
 * penghubung merchant ke kategori/jenis retribusi (reff_general/
 * reff_general_type).
 */
#[Table('merchant_general_retribusi_type')]
#[Guarded([])]
class MerchantGeneralRetribusiType extends Model
{
    use Auditable;
}
