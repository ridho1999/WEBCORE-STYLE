<?php

namespace CoreBank\Master\Modules\Base\Models;

use CoreBank\Master\Support\Auditable;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Padanan dari reff_reason_device di project lama. Tabel ini punya kolom
 * `type` yang membedakan alasan "unlink device" dari jenis lain; modul ini
 * (ReasonUnlinkDeviceModule) hanya menangani baris type='unlink' — baseQuery()
 * memfilternya, dan kolom DB defaultnya 'unlink' supaya baris baru otomatis
 * kena filter yang sama tanpa perlu form field tersembunyi.
 */
#[Table('reff_reason_device')]
#[Guarded([])]
class ReasonDevice extends Model
{
    use Auditable;
}
