<?php

namespace CoreBank\Master\Modules\Base\Models;

use CoreBank\Master\Support\Auditable;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Table('reff_business_type_tax')]
#[Guarded([])]
class BusinessTypeTax extends Model
{
    use Auditable;

    protected $appends = ['business_type_name'];

    public function businessType(): BelongsTo
    {
        return $this->belongsTo(BusinessType::class, 'business_type_id');
    }

    public function getBusinessTypeNameAttribute(): string
    {
        return $this->businessType?->name ?? '-';
    }
}
