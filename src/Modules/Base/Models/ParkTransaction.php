<?php

namespace CoreBank\Master\Modules\Base\Models;

use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Attributes\Table;
use CoreBank\Master\Support\Auditable;
use Illuminate\Database\Eloquent\Model;

/**
 * Padanan dari park_transaction di project lama — dipakai
 * ParkirReportModule, ParkMembershipReportModule, ParkirSummaryModule.
 */
#[Table('park_transaction')]
#[Guarded([])]
class ParkTransaction extends Model
{
    use Auditable;
}
