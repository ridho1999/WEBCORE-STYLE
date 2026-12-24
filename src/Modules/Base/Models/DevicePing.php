<?php

namespace CoreBank\Master\Modules\Base\Models;

use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Padanan dari device_ping di project lama — log ping EDC/device (waktu
 * ping terakhir + lokasi), dipakai MonitoringEdcMonitoring.
 */
#[Table('device_ping')]
#[Guarded([])]
class DevicePing extends Model
{
}
