<?php

namespace CoreBank\Master\Modules\Base\Models;

use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Attributes\Table;
use CoreBank\Master\Support\Auditable;
use Illuminate\Database\Eloquent\Model;

/**
 * Padanan bersih dari `transaction` (ledger transaksi generik) di project
 * lama — dipakai LaporanTransactionReport, LaporanRekapTrxReport,
 * SummaryLakupandaiSummary. id auto-increment ditambahkan di sistem baru
 * (tidak ada di project lama) supaya CursorPaginator tetap bekerja;
 * transaction_id tetap business key terpisah, mengikuti pola merchants.mid.
 */
#[Table('transaction')]
#[Guarded([])]
class Transaction extends Model
{
    use Auditable;
}
