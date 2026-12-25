<?php

namespace CoreBank\Master\Modules\Base\Models;

use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Attributes\Table;
use CoreBank\Master\Support\Auditable;
use Illuminate\Database\Eloquent\Model;

/**
 * Padanan dari general_retribusi_transaction di project lama — dipakai
 * RetribusiCustomReportModule, RetribusiHewanReportModule,
 * GeneralSummaryModule, HewanSummaryModule.
 */
#[Table('general_retribusi_transaction')]
#[Guarded([])]
class GeneralRetribusiTransaction extends Model
{
    use Auditable;
}
