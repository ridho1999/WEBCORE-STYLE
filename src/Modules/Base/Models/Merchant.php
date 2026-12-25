<?php

namespace CoreBank\Master\Modules\Base\Models;

use CoreBank\Master\Support\Auditable;
use CoreBank\Master\Support\Casts\SensitiveCast;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Table('merchants')]
#[Guarded([])]
class Merchant extends Model
{
    use SoftDeletes;
    use Auditable;

    /**
     * Dibaca oleh Auditable (snapshot audit) dan ModuleTable::maskSensitiveRows()
     * (Task 11) — nik (nomor identitas) dimasker di keduanya, bukan cuma salah satu.
     */
    public function sensitiveKeys(): array
    {
        return ['nik'];
    }

    /**
     * nik encrypted at rest (not just masked for display/export/audit) as of
     * the 2026-12-25 security review. Requires the `merchants.nik` column to
     * hold ciphertext (~230+ chars for a short value) rather than a raw NIK
     * — see 2026_12_25_000003_widen_sensitive_pii_columns_to_text migration.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'nik' => SensitiveCast::class,
        ];
    }
}
