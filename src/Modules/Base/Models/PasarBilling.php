<?php

namespace CoreBank\Master\Modules\Base\Models;

use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Attributes\Table;
use CoreBank\Master\Support\Auditable;
use Illuminate\Database\Eloquent\Model;

/**
 * Padanan dari pasar_billing di project lama — dipakai LaporanBillingMarketReport
 * dan ikut di-join di LaporanMarketReport (lewat pb.transaction_id).
 */
#[Table('pasar_billing')]
#[Guarded([])]
class PasarBilling extends Model
{
    use Auditable;
}
