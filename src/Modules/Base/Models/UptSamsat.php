<?php

namespace CoreBank\Master\Modules\Base\Models;

use CoreBank\Master\Support\Auditable;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Table('reff_upt_samsat')]
#[Guarded([])]
class UptSamsat extends Model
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
