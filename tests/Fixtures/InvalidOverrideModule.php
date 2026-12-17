<?php

namespace CoreBank\Master\Tests\Fixtures;

/**
 * Deliberately does NOT implement ModuleContract — used to assert
 * FullOverrideResolver::resolve() rejects it with InvalidFullOverrideException.
 */
class InvalidOverrideModule {}
