<?php

namespace CoreBank\Master\Modules\Base\Models;

use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Padanan dari reff_ticket_type di project lama — katalog tipe tiket.
 */
#[Table('reff_ticket_type')]
#[Guarded([])]
class ReffTicketType extends Model
{
    protected $primaryKey = 'ticket_type_id';

    public $incrementing = false;

    protected $keyType = 'integer';
}
