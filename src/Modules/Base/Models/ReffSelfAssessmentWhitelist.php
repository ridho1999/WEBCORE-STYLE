<?php

namespace CoreBank\Master\Modules\Base\Models;

use CoreBank\Master\Support\Auditable;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Padanan dari reff_self_assesment_whitelist di project lama (lihat
 * BaseSelfAssessmentRef) -- whitelist merchant/kota yang berhak pakai
 * self-assessment untuk dua jenis retribusi (Pasar/is_market_active,
 * Sampah/is_waste_active). Nama tabel diperbaiki ejaannya ("assessment",
 * bukan "assesment") -- tabel baru milik package ini, bukan salinan fisik
 * tabel lama. mid SENGAJA longgar (bukan FK/exists ke merchants.mid),
 * konsisten dengan pola TokoModule/WasteMemberModule.
 */
#[Table('reff_self_assessment_whitelist')]
#[Guarded([])]
class ReffSelfAssessmentWhitelist extends Model
{
    use Auditable;

    protected $appends = ['kota_name'];

    public function kota(): BelongsTo
    {
        return $this->belongsTo(Kota::class, 'kota_id');
    }

    public function getKotaNameAttribute(): string
    {
        return $this->kota?->name_kota ?? '-';
    }
}
