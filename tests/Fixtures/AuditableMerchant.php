<?php

namespace CoreBank\Master\Tests\Fixtures;

use CoreBank\Master\Support\Auditable;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

#[Table('merchants')]
#[Guarded([])]
class AuditableMerchant extends Model
{
    use Auditable;
}
