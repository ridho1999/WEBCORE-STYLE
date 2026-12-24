<?php

namespace CoreBank\Master\Modules\Base\Models;

use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Padanan dari event di project lama — log kode respons switching per
 * transaksi. Dipakai StatusTrxReportModule.
 */
#[Table('event')]
#[Guarded([])]
class Event extends Model
{
}
