<?php

namespace CoreBank\Master\Modules\Base\Models;

use CoreBank\Master\Support\Auditable;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Table('devices')]
#[Guarded([])]
class Device extends Model
{
    // use Auditable sama seperti Merchant (lihat Support\Auditable) — bukti
    // bahwa jejak audit created/updated/deleted bukan hal khusus Merchant,
    // melainkan pola generik yang berlaku untuk modul bisnis mana pun.
    use Auditable;

    /**
     * brand_name/merchant_name HARUS tampil di toArray() tanpa perubahan apa
     * pun di ModuleTable::loadPage() (yang memanggil $row->toArray() apa
     * adanya) — appends() adalah satu-satunya cara accessor Eloquent ikut
     * terbawa otomatis di situ.
     */
    protected $appends = ['brand_name', 'merchant_name'];

    public function brand(): BelongsTo
    {
        return $this->belongsTo(DeviceBrand::class, 'device_brand_id');
    }

    /**
     * owner key eksplisit 'mid' (bukan default 'id') — merchant_mid di sini
     * menunjuk ke Merchant::mid (business key yang unik), bukan Merchant::id.
     */
    public function merchant(): BelongsTo
    {
        return $this->belongsTo(Merchant::class, 'merchant_mid', 'mid');
    }

    public function getBrandNameAttribute(): string
    {
        return $this->brand?->name ?? '-';
    }

    public function getMerchantNameAttribute(): string
    {
        return $this->merchant?->name ?? '-';
    }
}
