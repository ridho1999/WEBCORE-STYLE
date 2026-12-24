<?php

namespace CoreBank\Master\Modules\Base\Models;

use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Padanan dari responsecode di project lama — katalog deskripsi kode
 * respons switching per service_id/bahasa. response_desc di sini adalah
 * padanan kolom `msg` di source lama (nama beda, makna sama).
 */
#[Table('responsecode')]
#[Guarded([])]
class ResponseCode extends Model
{
}
