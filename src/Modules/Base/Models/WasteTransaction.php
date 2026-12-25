<?php

namespace CoreBank\Master\Modules\Base\Models;

use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Attributes\Table;
use CoreBank\Master\Support\Auditable;
use Illuminate\Database\Eloquent\Model;

/**
 * Padanan dari waste_transaction di project lama — dipakai
 * SampahReportModule, SampahSummaryModule.
 */
#[Table('waste_transaction')]
#[Guarded([])]
class WasteTransaction extends Model
{
    use Auditable;
}
