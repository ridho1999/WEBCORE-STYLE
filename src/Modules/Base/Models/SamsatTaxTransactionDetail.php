<?php

namespace CoreBank\Master\Modules\Base\Models;

use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Attributes\Table;
use CoreBank\Master\Support\Auditable;
use Illuminate\Database\Eloquent\Model;

/**
 * Padanan samsat_tax_transaction_detail di project lama -- rincian komponen
 * pajak kendaraan per transaksi yang tidak muat di tax_transaction (kolom
 * samsat_* generik dari grup laporan_samsat, grup 13). Dipakai
 * SamsatFundRemittanceService/SamsatSlipDepositService untuk menghitung
 * distribusi dana ke instansi penerima.
 */
#[Table('samsat_tax_transaction_detail')]
#[Guarded([])]
class SamsatTaxTransactionDetail extends Model
{
    use Auditable;
}
