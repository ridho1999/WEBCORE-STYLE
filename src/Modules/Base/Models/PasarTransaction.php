<?php

namespace CoreBank\Master\Modules\Base\Models;

use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Attributes\Table;
use CoreBank\Master\Support\Auditable;
use Illuminate\Database\Eloquent\Model;

/**
 * Padanan dari pasar_transaction di project lama — dipakai
 * MarketReportModule dan PasarSummaryModule.
 */
#[Table('pasar_transaction')]
#[Guarded([])]
class PasarTransaction extends Model
{
    use Auditable;
}
