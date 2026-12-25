<?php

namespace CoreBank\Master\Modules\Base\Models;

use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Attributes\Table;
use CoreBank\Master\Support\Auditable;
use Illuminate\Database\Eloquent\Model;

/**
 * Padanan dari epajak_transaction di project lama — transaksi e-pajak
 * daerah (SPTPD). Dipakai EpajakReportModule, EpajakSummaryModule.
 */
#[Table('epajak_transaction')]
#[Guarded([])]
class EpajakTransaction extends Model
{
    use Auditable;
}
