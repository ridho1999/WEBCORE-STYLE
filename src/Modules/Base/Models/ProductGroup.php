<?php

namespace CoreBank\Master\Modules\Base\Models;

use CoreBank\Master\Support\Auditable;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Padanan bersih dari product_group di project lama — katalog generik
 * (dibedakan lewat kolom `gr`, mis. 'sekolah', 'univ', dll). Lihat catatan
 * historis di ProductModule: sempat dianggap "ambigu" karena dipakai dobel
 * oleh FeeBasedProductRef dan ReffSekolahRef, tapi investigasi lanjutan tier
 * Report & Summary membuktikan ini SATU tabel, bukan dua skema yang bentrok.
 */
#[Table('product_group')]
#[Guarded([])]
class ProductGroup extends Model
{
    use Auditable;

    protected $primaryKey = 'product_group_id';

    protected $keyType = 'string';

    public $incrementing = false;
}
