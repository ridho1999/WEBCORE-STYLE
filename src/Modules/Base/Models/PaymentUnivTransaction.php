<?php

namespace CoreBank\Master\Modules\Base\Models;

use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Attributes\Table;
use CoreBank\Master\Support\Auditable;
use Illuminate\Database\Eloquent\Model;

/**
 * Satu dari tiga tabel biller yang di-UNION oleh LaporanPaymentReport di
 * project lama (payment_pln_transaction, tax_transaction,
 * payment_univ_transaction) — bentuknya identik.
 */
#[Table('payment_univ_transaction')]
#[Guarded([])]
class PaymentUnivTransaction extends Model
{
    use Auditable;

    /**
     * account_number dimasker di audit log/export/tampilan (lihat
     * PaymentReportModule yang mengekspos kolom ini lewat UNION tiga tabel biller).
     */
    public function sensitiveKeys(): array
    {
        return ['account_number'];
    }
}
