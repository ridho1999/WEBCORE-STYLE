<?php

namespace CoreBank\Master\Modules\Base\Models;

use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Padanan dari config_map — key-value config generik (mis. id_brand_mobile,
 * bin_kredit_kkpd) yang di project lama dibaca lewat query, bukan konstanta
 * PHP. Dipakai beberapa laporan untuk menerjemahkan nilai dinamis ini.
 */
#[Table('config_map')]
#[Guarded([])]
class ConfigMap extends Model
{
    protected $primaryKey = 'config_map_id';

    protected $keyType = 'string';

    public $incrementing = false;
}
