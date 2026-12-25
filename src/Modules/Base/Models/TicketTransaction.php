<?php

namespace CoreBank\Master\Modules\Base\Models;

use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Attributes\Table;
use CoreBank\Master\Support\Auditable;
use Illuminate\Database\Eloquent\Model;

/**
 * Padanan dari ticket_transaction di project lama — dipakai
 * TiketReportModule, TiketSummaryModule.
 */
#[Table('ticket_transaction')]
#[Guarded([])]
class TicketTransaction extends Model
{
    use Auditable;
}
