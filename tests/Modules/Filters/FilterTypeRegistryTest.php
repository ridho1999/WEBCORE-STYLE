<?php

namespace CoreBank\Master\Tests\Modules\Filters;

use CoreBank\Master\Modules\Filters\Exceptions\UnknownFilterTypeException;
use CoreBank\Master\Modules\Filters\FilterTypeRegistry;
use CoreBank\Master\Tests\TestCase;

class FilterTypeRegistryTest extends TestCase
{
    public function test_unknown_filter_type_throws(): void
    {
        $this->expectException(UnknownFilterTypeException::class);

        (new FilterTypeRegistry())->applierFor('does-not-exist');
    }

    public function test_resolve_source_returns_static_array_unchanged(): void
    {
        $this->assertSame(['active', 'inactive'], (new FilterTypeRegistry())->resolveSource(['active', 'inactive']));
    }

    public function test_resolve_source_invokes_closure_for_dynamic_lookup(): void
    {
        $resolved = (new FilterTypeRegistry())->resolveSource(fn () => ['jakarta' => 'Jakarta', 'bandung' => 'Bandung']);

        $this->assertSame(['jakarta' => 'Jakarta', 'bandung' => 'Bandung'], $resolved);
    }
}
