<?php

namespace CoreBank\Master\Modules\Base\Models;

use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Padanan bersih dari transfer_transaction di project lama — dipakai
 * seluruh grup "transfer_transaction" tier Report & Summary (lihat
 * PaymentMdrReportModule, SaleReportModule, SamsatV2ReportModule,
 * TransferReportModule, FeeBasedMdrSummaryModule, MerchantSummaryModule,
 * PenjualanSummaryModule).
 */
#[Table('transfer_transaction')]
#[Guarded([])]
class TransferTransaction extends Model
{
}
