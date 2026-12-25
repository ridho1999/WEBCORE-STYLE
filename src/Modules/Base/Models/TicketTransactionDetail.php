<?php

namespace CoreBank\Master\Modules\Base\Models;

use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Attributes\Table;
use CoreBank\Master\Support\Auditable;
use Illuminate\Database\Eloquent\Model;

/**
 * Padanan dari ticket_transaction_detail di project lama — baris detail
 * (qty, harga) per jenis tiket (mttid) dalam satu transaksi tiket.
 */
#[Table('ticket_transaction_detail')]
#[Guarded([])]
class TicketTransactionDetail extends Model
{
    use Auditable;
}
