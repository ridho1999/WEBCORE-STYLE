<?php

namespace CoreBank\Master\Modules\Base\Models;

use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Attributes\Table;
use CoreBank\Master\Support\Auditable;
use Illuminate\Database\Eloquent\Model;

/**
 * Padanan dari general_retribusi_transaction di project lama — dipakai
 * RetribusiCustomReportModule, RetribusiHewanReportModule,
 * GeneralSummaryModule, HewanSummaryModule.
 */
#[Table('general_retribusi_transaction')]
#[Guarded([])]
class GeneralRetribusiTransaction extends Model
{
    use Auditable;

    /**
     * 2026-12-26 audit finding: card_no is a real card PAN (BIN-prefix
     * matching logic elsewhere, e.g. `card_no LIKE '627653%'`, proves it
     * isn't a token) that sat on this table fully unmasked -- this model
     * had no sensitiveKeys() at all before this fix. Masking-only,
     * deliberately NOT SensitiveCast: see TransferTransaction for why
     * (raw SQL BIN-prefix matching against this exact column elsewhere
     * in the codebase would break if it were encrypted).
     */
    public function sensitiveKeys(): array
    {
        return ['card_no'];
    }
}
