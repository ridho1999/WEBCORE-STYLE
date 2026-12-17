<?php

namespace CoreBank\Master\Tests\Fixtures;

use CoreBank\Master\Modules\Base\MerchantModule;

/**
 * Deliberately a zero-behavior-change subclass of MerchantModule: it exists
 * purely to prove (type-wise) that Registry::resolve()/FullOverrideResolver
 * returned THIS class rather than the base MerchantModule, without altering
 * any column/query/field behavior that other tests (e.g. ModuleTableTest's
 * pre-existing Task 4 cases) rely on.
 */
class ValidFullOverrideMerchantModule extends MerchantModule {}
