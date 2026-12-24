<?php

namespace CoreBank\Master\Modules\Base\Models;

use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Padanan dari reff_brand di project lama — dipakai khusus
 * GeneralSummaryModule/HewanSummaryModule, yang join langsung ke
 * reff_brand.name_brand (berbeda dari pola config_map 'id_brand_mobile'
 * yang dipakai modul lain di tier ini).
 */
#[Table('reff_brand')]
#[Guarded([])]
class ReffBrand extends Model
{
    protected $primaryKey = 'id_brand';

    public $incrementing = false;

    protected $keyType = 'integer';
}
