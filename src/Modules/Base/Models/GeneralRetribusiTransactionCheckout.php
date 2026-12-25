<?php

namespace CoreBank\Master\Modules\Base\Models;

use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Attributes\Table;
use CoreBank\Master\Support\Auditable;
use Illuminate\Database\Eloquent\Model;

/**
 * Padanan dari general_retribusi_transaction_checkout di project lama —
 * sisa/jumlah awal tiket retribusi hewan yang belum/sudah terjual.
 */
#[Table('general_retribusi_transaction_checkout')]
#[Guarded([])]
class GeneralRetribusiTransactionCheckout extends Model
{
    use Auditable;
}
