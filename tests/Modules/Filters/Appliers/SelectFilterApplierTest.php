<?php

namespace CoreBank\Master\Tests\Modules\Filters\Appliers;

use CoreBank\Master\Modules\Base\Models\Merchant;
use CoreBank\Master\Modules\Filters\Appliers\SelectFilterApplier;
use CoreBank\Master\Tests\TestCase;

class SelectFilterApplierTest extends TestCase
{
    public function test_applies_equality_constraint_to_query(): void
    {
        $query = (new SelectFilterApplier())->apply(Merchant::query(), 'status', 'active');

        $this->assertSame('=', $query->getQuery()->wheres[0]['operator']);
        $this->assertSame('status', $query->getQuery()->wheres[0]['column']);
        $this->assertSame('active', $query->getBindings()[0]);
    }
}
