<?php

namespace CoreBank\Master\Modules\Base\Models;

use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Attributes\Table;
use CoreBank\Master\Support\Auditable;
use Illuminate\Database\Eloquent\Model;

/**
 * Padanan dari pos_reward_detail di project lama — baris reward per
 * kasir/parent di bawah satu pos_reward.
 */
#[Table('pos_reward_detail')]
#[Guarded([])]
class PosRewardDetail extends Model
{
    use Auditable;

    /**
     * account_number dimasker di audit log/export/tampilan (lihat
     * PumPoscaSummaryModule/PumPosCaReportModule yang mengekspos kolom ini).
     */
    public function sensitiveKeys(): array
    {
        return ['account_number'];
    }
}
