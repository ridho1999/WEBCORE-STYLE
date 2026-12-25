<?php

namespace CoreBank\Master\Tests\Modules;

use CoreBank\Master\Modules\ModuleCatalog;
use CoreBank\Master\Modules\Registry;
use CoreBank\Master\Tests\TestCase;

class ModuleCatalogTest extends TestCase
{
    public function test_registered_includes_the_merchant_module(): void
    {
        $this->assertSame('Merchant', ModuleCatalog::registered()['merchant'] ?? null);
    }

    public function test_registered_has_a_non_empty_label_for_every_key(): void
    {
        foreach (ModuleCatalog::registered() as $key => $label) {
            $this->assertNotSame('', trim($label), "Module [{$key}] has an empty label.");
        }
    }

    /**
     * Portal (portal-provisioning) can only manage feature flags for modules
     * that appear here, because it never boots MasterServiceProvider and so
     * cannot reach Registry::keys() directly. If a module is registered in
     * Registry but missing here, Portal silently can't see it; if a key is
     * listed here but was never registered, it's dead config. Either
     * direction of drift fails this test.
     */
    public function test_registered_keys_match_the_registry_exactly(): void
    {
        $registry = $this->app->make(Registry::class);

        $registeredKeys = array_keys(ModuleCatalog::registered());
        $registryKeys = $registry->keys();

        sort($registeredKeys);
        sort($registryKeys);

        $this->assertSame(
            $registryKeys,
            $registeredKeys,
            'ModuleCatalog::registered() has drifted from the modules registered in MasterServiceProvider. '
            .'Add (or remove) the module key in both places.'
        );
    }
}
