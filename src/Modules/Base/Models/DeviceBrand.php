<?php

namespace CoreBank\Master\Modules\Base\Models;

use CoreBank\Master\Support\Auditable;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

#[Table('device_brands')]
#[Guarded([])]
class DeviceBrand extends Model
{
    // Sama seperti Merchant/Device — begitu DeviceBrand dikelola lewat
    // BrandModule (bukan cuma dibaca sebagai lookup), create/update/delete
    // harus tercatat di audit trail seperti modul bisnis lainnya.
    use Auditable;
}
