<?php

namespace CoreBank\Master\Modules\Base\Models;

use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Attributes\Table;
use CoreBank\Master\Support\Auditable;
use Illuminate\Database\Eloquent\Model;

/**
 * Padanan dari general_retribusi_checkout_batch di project lama — batch
 * no. resi checkout tiket retribusi hewan (bisa lebih dari satu per
 * transaksi, digabung jadi satu string di laporan).
 */
#[Table('general_retribusi_checkout_batch')]
#[Guarded([])]
class GeneralRetribusiCheckoutBatch extends Model
{
    use Auditable;
}
