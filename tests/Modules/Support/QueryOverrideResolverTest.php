<?php

namespace CoreBank\Master\Tests\Modules\Support;

use CoreBank\Master\Modules\Base\Models\Merchant;
use CoreBank\Master\Modules\Support\QueryOverrideResolver;
use CoreBank\Master\Tests\TestCase;

class QueryOverrideResolverTest extends TestCase
{
    public function test_null_override_returns_base_query_unchanged(): void
    {
        $base = Merchant::query();

        $resolved = (new QueryOverrideResolver())->resolve($base, null);

        $this->assertSame($base, $resolved);
    }

    public function test_override_closure_is_invoked_with_base_query(): void
    {
        $base = Merchant::query();
        $received = null;

        $override = function ($query) use (&$received) {
            $received = $query;

            return $query->where('status', 'active');
        };

        $resolved = (new QueryOverrideResolver())->resolve($base, $override);

        $this->assertSame($base, $received);
        $this->assertCount(1, $resolved->getQuery()->wheres);
    }
}
