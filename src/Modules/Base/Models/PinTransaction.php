<?php

namespace CoreBank\Master\Modules\Base\Models;

use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Attributes\Table;
use CoreBank\Master\Support\Auditable;
use Illuminate\Database\Eloquent\Model;

/**
 * Padanan bersih dari pin_transaction di project lama — dipakai
 * PinpadReportModule dan PinpadV2ReportModule.
 */
#[Table('pin_transaction')]
#[Guarded([])]
class PinTransaction extends Model
{
    use Auditable;
}
