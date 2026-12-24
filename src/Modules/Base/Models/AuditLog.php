<?php

namespace CoreBank\Master\Modules\Base\Models;

use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Padanan dari AuditTrailConfig/audits (lama) — tapi membaca audit_logs
 * milik sistem baru sendiri (diisi otomatis oleh AuditService lewat trait
 * Auditable di setiap modul bisnis), bukan merekonstruksi join ke
 * audits/users_admin/groups_admin lama yang tabel-tabelnya tidak ada lagi
 * di skema baru. Sengaja TIDAK memakai Auditable sendiri — log tidak
 * melacak dirinya sendiri — dan tidak pernah ditulis lewat modul ini
 * (lihat AuditTrailModule::actions(), semua false).
 */
#[Table('audit_logs')]
#[Guarded([])]
class AuditLog extends Model
{
    public $timestamps = false;

    protected $casts = [
        'created_at' => 'datetime',
    ];

    protected $appends = ['actor_name'];

    public function getActorNameAttribute(): string
    {
        if (empty($this->actor) || $this->actor === 'system') {
            return 'System';
        }

        if (ctype_digit((string) $this->actor)) {
            return User::find($this->actor)?->username ?? ('User #'.$this->actor);
        }

        return $this->actor;
    }
}
