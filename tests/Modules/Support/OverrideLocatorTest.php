<?php

namespace CoreBank\Master\Tests\Modules\Support;

use CoreBank\Master\Modules\Support\OverrideLocator;
use CoreBank\Master\Tests\Fixtures\ValidFullOverrideMerchantModule;
use CoreBank\Master\Tests\TestCase;

class OverrideLocatorTest extends TestCase
{
    public function test_full_override_class_for_returns_null_when_no_file(): void
    {
        $locator = new OverrideLocator(__DIR__.'/../../Fixtures/overrides');

        $this->assertNull($locator->fullOverrideClassFor('merchant'));
    }

    public function test_full_override_class_for_returns_class_string_when_file_exists(): void
    {
        $locator = new OverrideLocator(__DIR__.'/../../Fixtures/overrides-full');

        $this->assertSame(ValidFullOverrideMerchantModule::class, $locator->fullOverrideClassFor('merchant'));
    }

    public function test_column_overrides_for_returns_empty_array_when_no_file(): void
    {
        $locator = new OverrideLocator(__DIR__.'/../../Fixtures/overrides');

        $this->assertSame([], $locator->columnOverridesFor('merchant'));
    }

    public function test_column_overrides_for_returns_file_contents_when_exists(): void
    {
        $locator = new OverrideLocator(__DIR__.'/../../Fixtures/overrides-columns');

        $this->assertSame(['remove' => ['status']], $locator->columnOverridesFor('merchant'));
    }

    public function test_query_override_for_returns_null_when_no_file(): void
    {
        $locator = new OverrideLocator(__DIR__.'/../../Fixtures/overrides');

        $this->assertNull($locator->queryOverrideFor('merchant'));
    }

    public function test_query_override_for_returns_closure_when_exists(): void
    {
        $locator = new OverrideLocator(__DIR__.'/../../Fixtures/overrides-query');

        $this->assertInstanceOf(\Closure::class, $locator->queryOverrideFor('merchant'));
    }
}
