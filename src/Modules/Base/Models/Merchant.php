<?php

namespace CoreBank\Master\Modules\Base\Models;

use CoreBank\Master\Support\Auditable;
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
}
