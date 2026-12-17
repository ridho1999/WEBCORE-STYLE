<?php

namespace CoreBank\Master\Tests\Modules\Filters\Appliers;

use CoreBank\Master\Modules\Base\Models\Merchant;
use CoreBank\Master\Modules\Filters\Appliers\TextFilterApplier;
use CoreBank\Master\Tests\TestCase;

class TextFilterApplierTest extends TestCase
{
    public function test_applies_like_constraint_to_query(): void
    {
        $query = (new TextFilterApplier())->apply(Merchant::query(), 'name', 'Toko');

        $this->assertSame('like', $query->getQuery()->wheres[0]['operator']);
        $this->assertSame('name', $query->getQuery()->wheres[0]['column']);
        $this->assertSame('%Toko%', $query->getBindings()[0]);
    }
}
