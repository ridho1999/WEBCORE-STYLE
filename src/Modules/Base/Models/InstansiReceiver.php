<?php

namespace CoreBank\Master\Modules\Base\Models;

use CoreBank\Master\Support\Auditable;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Table('reff_instansi_receiver')]
#[Guarded([])]
class InstansiReceiver extends Model
{
    use Auditable;

    /**
     * `group` (provinsi/jasaraharja/polda/kabkota) dan `kota_id` (hanya
     * relevan untuk grup kabkota) -- retrofit subsistem rekonsiliasi dana
     * Samsat (2026-12-25), lihat tests/TestCase.php untuk alasan desainnya.
     * kota_name di-append sama seperti Device::brand_name/merchant_name,
     * supaya ModuleTable::loadPage() (yang memanggil toArray() apa adanya)
     * tetap bisa menampilkannya sebagai kolom biasa tanpa join di baseQuery().
     */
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
