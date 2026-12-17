<?php

namespace CoreBank\Master\Tests\Fixtures;

use CoreBank\Master\Support\Auditable;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

#[Table('merchants')]
#[Guarded([])]
class SensitiveAuditableMerchant extends Model
{
    use Auditable;

    public function sensitiveKeys(): array
    {
        return ['nik'];
    }
}
