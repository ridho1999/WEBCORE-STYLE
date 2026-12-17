<?php

namespace CoreBank\Master\Tests\Modules\Filters\Appliers;

use CoreBank\Master\Modules\Base\Models\Merchant;
use CoreBank\Master\Modules\Filters\Appliers\DateRangeFilterApplier;
use CoreBank\Master\Tests\TestCase;

class DateRangeFilterApplierTest extends TestCase
{
    public function test_applies_between_constraint_to_query(): void
    {
        $query = (new DateRangeFilterApplier())->apply(
            Merchant::query(),
            'created_at',
            ['from' => '2026-01-01', 'to' => '2026-01-31']
        );

        $this->assertSame('between', $query->getQuery()->wheres[0]['type']);
        $this->assertSame('created_at', $query->getQuery()->wheres[0]['column']);
        $this->assertSame(['2026-01-01', '2026-01-31'], $query->getQuery()->wheres[0]['values']);
    }
}
