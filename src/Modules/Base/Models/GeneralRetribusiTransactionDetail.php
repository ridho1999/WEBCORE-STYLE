<?php

namespace CoreBank\Master\Modules\Base\Models;

use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Attributes\Table;
use CoreBank\Master\Support\Auditable;
use Illuminate\Database\Eloquent\Model;

/**
 * Padanan dari general_retribusi_transaction_detail di project lama —
 * rincian qty & harga per transaksi retribusi.
 */
#[Table('general_retribusi_transaction_detail')]
#[Guarded([])]
class GeneralRetribusiTransactionDetail extends Model
{
    use Auditable;
}
