<?php

namespace CoreBank\Master\Modules\Base\Models;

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
    protected $primaryKey = 'service_id';

    protected $keyType = 'string';

    public $incrementing = false;
}
