<?php

namespace CoreBank\Master\Modules\Base\Models;

use CoreBank\Master\Support\Auditable;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Padanan dari merchant_ticket_type di project lama — tabel pivot yang
 * memetakan satu jenis tiket merchant (mttid) ke kategori (reff_ticket)
 * dan tipe (reff_ticket_type).
 */
#[Table('merchant_ticket_type')]
#[Guarded([])]
class MerchantTicketType extends Model
{
    use Auditable;

    protected $primaryKey = 'mttid';
}
