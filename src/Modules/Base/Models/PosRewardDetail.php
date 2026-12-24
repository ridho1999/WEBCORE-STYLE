<?php

namespace CoreBank\Master\Modules\Base\Models;

use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Padanan dari pos_reward_detail di project lama — baris reward per
 * kasir/parent di bawah satu pos_reward.
 */
#[Table('pos_reward_detail')]
#[Guarded([])]
class PosRewardDetail extends Model
{
}
