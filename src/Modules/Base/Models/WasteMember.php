<?php

namespace CoreBank\Master\Modules\Base\Models;

use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Attributes\Table;
use CoreBank\Master\Support\Auditable;
use Illuminate\Database\Eloquent\Model;

/**
 * Padanan dari waste_member di project lama — anggota/pelanggan
 * retribusi sampah.
 */
#[Table('waste_member')]
#[Guarded([])]
class WasteMember extends Model
{
    use Auditable;
}
