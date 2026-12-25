<?php

namespace CoreBank\Master\Modules\Base\Models;

use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Attributes\Table;
use CoreBank\Master\Support\Auditable;
use Illuminate\Database\Eloquent\Model;

/**
 * Padanan dari park_membership di project lama — pelanggan berlangganan
 * parkir.
 */
#[Table('park_membership')]
#[Guarded([])]
class ParkMembership extends Model
{
    use Auditable;
}
