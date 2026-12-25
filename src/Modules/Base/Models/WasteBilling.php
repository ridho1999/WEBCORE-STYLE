<?php

namespace CoreBank\Master\Modules\Base\Models;

use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Attributes\Table;
use CoreBank\Master\Support\Auditable;
use Illuminate\Database\Eloquent\Model;

/**
 * Padanan dari waste_billing di project lama — tagihan sampah bulanan
 * per waste_member. Dipakai BillingSampahReportModule.
 */
#[Table('waste_billing')]
#[Guarded([])]
class WasteBilling extends Model
{
    use Auditable;
}
