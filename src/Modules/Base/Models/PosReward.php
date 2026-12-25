<?php

namespace CoreBank\Master\Modules\Base\Models;

use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Attributes\Table;
use CoreBank\Master\Support\Auditable;
use Illuminate\Database\Eloquent\Model;

/**
 * Padanan dari pos_reward di project lama — header reward per bulan per
 * merchant (reward_type_id 1 = PUM, 2 = PUM POSCa). Dipakai
 * PumReportModule, PumPosCaReportModule, PumPoscaSummaryModule.
 */
#[Table('pos_reward')]
#[Guarded([])]
class PosReward extends Model
{
    use Auditable;
}
