<?php

namespace CoreBank\Master\Modules\Base\Models;

use CoreBank\Master\Support\Auditable;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Padanan dari reff_retribution di project lama -- katalog kategori
 * retribusi yang dipakai PenaltyModule/PenaltyParkModule untuk join label
 * (retribution_id 1=parkir, 2/3=umum/hewan). SENGAJA tabel terpisah dari
 * ReffGeneral (reff_general, RetribusiGeneralModule) -- lihat docblock
 * PenaltyModule untuk alasan ketidaksesuaian nama ini dengan skema lama.
 */
#[Table('reff_retribution')]
#[Guarded([])]
class ReffRetribution extends Model
{
    use Auditable;
}
