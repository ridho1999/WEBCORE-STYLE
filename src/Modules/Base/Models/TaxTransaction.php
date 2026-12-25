<?php

namespace CoreBank\Master\Modules\Base\Models;

use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Attributes\Table;
use CoreBank\Master\Support\Auditable;
use Illuminate\Database\Eloquent\Model;

/**
 * Satu dari tiga tabel biller yang di-UNION oleh LaporanPaymentReport di
 * project lama. Catatan: tax_transaction juga dipakai tersendiri oleh grup
 * Samsat (LaporanSamsatReport dkk) dengan kolom samsat_* tambahan — kolom
 * itu akan ditambahkan ke migration saat grup itu dikerjakan, mengikuti
 * riwayat ALTER TABLE yang sama persis di project lama.
 */
#[Table('tax_transaction')]
#[Guarded([])]
class TaxTransaction extends Model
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
