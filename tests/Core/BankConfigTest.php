<?php

namespace CoreBank\Master\Tests\Core;

use CoreBank\Master\Core\BankConfig;
use CoreBank\Master\Tests\TestCase;

class BankConfigTest extends TestCase
{
    public function test_loads_fields_from_config_file(): void
    {
        $config = BankConfig::load(__DIR__.'/../Fixtures/bank.config.sample.php');

        $this->assertSame('demo', $config->code());
        $this->assertSame('Bank Demo', $config->name());
        $this->assertSame('Asia/Jakarta', $config->timezone());
        $this->assertSame(['connection' => 'tenant', 'database' => 'demo_tenant'], $config->dbConnection());
        $this->assertSame(['primary_color' => '#0a66c2'], $config->theme());
        $this->assertSame(__DIR__.'/../Fixtures/overrides', $config->overridesPath());
    }
}
