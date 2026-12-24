<?php

namespace CoreBank\Master\Modules\Base\Models;

use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Padanan dari reff_billing_status di project lama — katalog status tagihan
 * pasar (termasuk status "diputihkan" yang dicek berdasar id di
 * LaporanBillingMarketReport/formatRow()).
 */
#[Table('reff_billing_status')]
#[Guarded([])]
class ReffBillingStatus extends Model
{
    protected $primaryKey = 'billing_status_id';

    public $incrementing = false;

    protected $keyType = 'integer';
}
