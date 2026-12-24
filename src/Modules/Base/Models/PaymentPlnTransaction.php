<?php

namespace CoreBank\Master\Modules\Base\Models;

use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Satu dari tiga tabel biller yang di-UNION oleh LaporanPaymentReport di
 * project lama (payment_pln_transaction, tax_transaction,
 * payment_univ_transaction) — bentuknya identik, lihat PaymentTransactionUnion.
 */
#[Table('payment_pln_transaction')]
#[Guarded([])]
class PaymentPlnTransaction extends Model
{
}
