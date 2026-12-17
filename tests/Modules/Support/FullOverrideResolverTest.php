<?php

namespace CoreBank\Master\Tests\Modules\Support;

use CoreBank\Master\Modules\Exceptions\InvalidFullOverrideException;
use CoreBank\Master\Modules\Support\FullOverrideResolver;
use CoreBank\Master\Tests\Fixtures\InvalidOverrideModule;
use CoreBank\Master\Tests\Fixtures\ValidFullOverrideMerchantModule;
use CoreBank\Master\Tests\TestCase;

class FullOverrideResolverTest extends TestCase
{
    public function test_resolves_valid_full_override_class(): void
    {
        $module = (new FullOverrideResolver())->resolve('merchant', ValidFullOverrideMerchantModule::class);

        $this->assertInstanceOf(ValidFullOverrideMerchantModule::class, $module);
    }

    public function test_rejects_class_not_implementing_contract(): void
    {
        $this->expectException(InvalidFullOverrideException::class);

        (new FullOverrideResolver())->resolve('merchant', InvalidOverrideModule::class);
    }
}
