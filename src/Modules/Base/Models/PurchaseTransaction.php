<?php

namespace CoreBank\Master\Modules\Base\Models;

use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Padanan bersih dari purchase_transaction di project lama — dipakai
 * FeebasedAgentReportModule dan PurchaseReportModule.
 */
#[Table('purchase_transaction')]
#[Guarded([])]
class PurchaseTransaction extends Model
{
}
