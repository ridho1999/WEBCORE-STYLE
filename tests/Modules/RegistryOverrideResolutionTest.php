<?php

namespace CoreBank\Master\Tests\Modules;

use CoreBank\Master\Modules\Base\MerchantModule;
use CoreBank\Master\Modules\Registry;
use CoreBank\Master\Modules\Support\OverrideLocator;
use CoreBank\Master\Tests\Fixtures\ValidFullOverrideMerchantModule;
use CoreBank\Master\Tests\TestCase;

class RegistryOverrideResolutionTest extends TestCase
{
    private function registry(): Registry
    {
        $registry = new Registry();
        $registry->register('merchant', MerchantModule::class);

        return $registry;
    }

    public function test_resolve_returns_full_override_instance_when_override_file_exists(): void
    {
        $overrides = new OverrideLocator(__DIR__.'/../Fixtures/overrides-full');

        $module = $this->registry()->resolve('merchant', $overrides);

        $this->assertInstanceOf(ValidFullOverrideMerchantModule::class, $module);
    }

    public function test_resolve_applies_column_override_when_only_column_file_exists(): void
    {
        $overrides = new OverrideLocator(__DIR__.'/../Fixtures/overrides-columns');

        $module = $this->registry()->resolve('merchant', $overrides);

        $this->assertNotInstanceOf(ValidFullOverrideMerchantModule::class, $module);
        $keys = array_column($module->columns(), 'key');
        $this->assertNotContains('status', $keys);
        $this->assertContains('mid', $keys);
    }

    public function test_resolve_returns_base_when_no_override_files_exist(): void
    {
        // Tidak ada file override sama sekali: Registry::resolve() tetap membungkus
        // jadi ResolvedModule (lihat Interfaces Task 8), tapi ColumnOverrideResolver/
        // QueryOverrideResolver dengan override kosong mengembalikan kolom/query Base
        // tanpa perubahan apa pun — perilakunya identik dengan MerchantModule apa adanya.
        $overrides = new OverrideLocator(__DIR__.'/../Fixtures/overrides');

        $module = $this->registry()->resolve('merchant', $overrides);
        $base = new MerchantModule();

        $this->assertNotInstanceOf(ValidFullOverrideMerchantModule::class, $module);
        $this->assertSame($base->columns(), $module->columns());
        $this->assertSame($base->formFields(), $module->formFields());
        $keys = array_column($module->columns(), 'key');
        $this->assertContains('status', $keys);
    }
}
