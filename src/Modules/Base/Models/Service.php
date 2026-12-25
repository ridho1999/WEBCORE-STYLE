<?php

namespace CoreBank\Master\Modules\Base\Models;

use CoreBank\Master\Support\Auditable;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Padanan dari `service` di project lama — katalog service/produk transaksi.
 * service_group dipakai LaporanRekapTrxReport untuk mengelompokkan jenis
 * transaksi (mis. 'antarbank'/'transfer' digabung jadi 'trf').
 */
#[Table('service')]
#[Guarded([])]
class Service extends Model
{
    use Auditable;

    protected $primaryKey = 'service_id';

    protected $keyType = 'string';

    public $incrementing = false;
}
