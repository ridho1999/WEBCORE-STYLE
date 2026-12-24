<?php

namespace CoreBank\Master\Modules\Base\Models;

use CoreBank\Master\Support\Auditable;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Table('users')]
#[Guarded([])]
class User extends Model
{
    use Auditable;

    protected $appends = ['role_description'];

    /**
     * 'hashed' (cast bawaan Eloquent sejak Laravel 10): nilai di-hash lewat
     * Hash::make() otomatis setiap kali atribut ini di-set lalu model
     * disimpan — berlaku baik lewat User::create()/fill()+save() maupun
     * CrudActionService::create()/update() (yang keduanya cuma fill()+save()
     * generik), jadi tidak ada penanganan khusus password di CrudActionService.
     * Sudah berupa hash pun tidak di-hash ulang (Eloquent mendeteksi hash
     * bcrypt/argon2i yang valid dan membiarkannya).
     */
    protected $casts = [
        'password' => 'hashed',
    ];

    /**
     * Dibaca oleh Auditable (snapshot audit) — password TIDAK PERNAH masuk ke
     * audit_logs meski sudah berbentuk hash, konsisten dengan nik di Merchant.
     */
    public function sensitiveKeys(): array
    {
        return ['password'];
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    public function getRoleDescriptionAttribute(): string
    {
        return $this->role?->description ?? '-';
    }
}
