<?php

namespace CoreBank\Master\Modules\Base\Models;

use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Padanan dari reff_ticket di project lama — katalog kategori tiket.
 */
#[Table('reff_ticket')]
#[Guarded([])]
class ReffTicket extends Model
{
    protected $primaryKey = 'ticket_id';

    public $incrementing = false;

    protected $keyType = 'integer';
}
