<?php

namespace CoreBank\Master\Modules\Base\Models;

use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Padanan dari reff_fee_based_product — baris per (product_group_id,
 * fee_based_id) dipakai FeeBasedProductRef untuk pivot nominal/persentase fee.
 */
#[Table('reff_fee_based_product')]
#[Guarded([])]
class ReffFeeBasedProduct extends Model
{
}
