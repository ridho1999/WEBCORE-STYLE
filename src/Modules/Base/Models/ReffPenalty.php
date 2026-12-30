<?php

namespace CoreBank\Master\Modules\Base\Models;

use CoreBank\Master\Support\Auditable;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Padanan dari reff_penalty di project lama (lihat BasePenaltyReport /
 * BasePenaltyParkReport) -- satu tabel fisik dipakai BERSAMA oleh dua
 * feature_code berbeda, didiskriminasi lewat retribution_id:
 * retribution_id = 1 -> "Denda Parkir" (PenaltyParkModule)
 * retribution_id IN (2, 3) -> "Denda Retribusi" (PenaltyModule)
 *
 * Disederhanakan: tidak membawa pivot reff_penalty_merchant (daftar
 * merchant yang kena denda) di batch ini -- katalog tarif denda saja,
 * sama seperti pola "simplified" modul Ref lain di tier ini.
 */
#[Table('reff_penalty')]
#[Guarded([])]
class ReffPenalty extends Model
{
    use Auditable;

    protected $appends = ['retribution_name', 'kode_cabang'];

    public function retribution(): BelongsTo
    {
        return $this->belongsTo(ReffRetribution::class, 'retribution_id');
    }

    public function cabang(): BelongsTo
    {
        return $this->belongsTo(Cabang::class, 'cabang_id');
    }

    public function getRetributionNameAttribute(): string
    {
        return $this->retribution?->name ?? '-';
    }

    public function getKodeCabangAttribute(): string
    {
        return $this->cabang?->kode_cabang ?? '-';
    }
}
