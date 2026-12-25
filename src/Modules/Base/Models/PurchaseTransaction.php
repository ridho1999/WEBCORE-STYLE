<?php

namespace CoreBank\Master\Modules\Base\Models;

use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Attributes\Table;
use CoreBank\Master\Support\Auditable;
use Illuminate\Database\Eloquent\Model;

/**
 * Padanan bersih dari purchase_transaction di project lama — dipakai
 * FeebasedAgentReportModule dan PurchaseReportModule.
 */
#[Table('purchase_transaction')]
#[Guarded([])]
class PurchaseTransaction extends Model
{
    use Auditable;

    /**
     * account_number dimasker di audit log/export/tampilan (lihat
     * PurchaseReportModule yang mengekspos kolom ini).
     */
    public function sensitiveKeys(): array
    {
        return ['account_number'];
    }
}
