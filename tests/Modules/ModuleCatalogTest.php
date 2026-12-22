<?php

namespace CoreBank\Master\Tests\Modules;

use CoreBank\Master\Modules\ModuleCatalog;
use CoreBank\Master\Tests\TestCase;

class ModuleCatalogTest extends TestCase
{
    public function test_registered_lists_the_merchant_module(): void
    {
        $this->assertSame(['merchant' => 'Merchant'], ModuleCatalog::registered());
    }
}
