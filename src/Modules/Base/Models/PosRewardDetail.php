<?php

namespace CoreBank\Master\Modules\Base\Models;

use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Attributes\Table;
use CoreBank\Master\Support\Auditable;
use CoreBank\Master\Support\Casts\SensitiveCast;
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

    /**
     * account_number encrypted at rest (not just masked for display/export/
     * audit) as of the 2026-12-25 security review. Requires this table's
     * account_number column to hold ciphertext (~230+ chars for a short
     * value) rather than a raw account number — see
     * 2026_12_25_000003_widen_sensitive_pii_columns_to_text migration.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'account_number' => SensitiveCast::class,
        ];
    }
}
