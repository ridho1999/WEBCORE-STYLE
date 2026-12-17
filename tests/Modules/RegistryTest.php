<?php

namespace CoreBank\Master\Tests\Modules;

use CoreBank\Master\Modules\Contracts\ModuleContract;
use CoreBank\Master\Modules\Exceptions\ModuleNotFoundException;
use CoreBank\Master\Modules\Registry;
use CoreBank\Master\Tests\Fixtures\StubModule;
use CoreBank\Master\Tests\TestCase;

class RegistryTest extends TestCase
{
    public function test_registers_and_resolves_a_module(): void
    {
        $registry = new Registry();
        $registry->register('stub', StubModule::class);

        $this->assertTrue($registry->has('stub'));
        $resolved = $registry->resolveBase('stub');
        $this->assertInstanceOf(ModuleContract::class, $resolved);
        $this->assertSame('stub', $resolved->key());
        $this->assertSame([], $resolved->formFields());
        $this->assertSame([], $resolved->filters());
        $this->assertSame(
            ['create' => false, 'update' => false, 'delete' => false, 'export' => false, 'import' => false],
            $resolved->actions()
        );
        $this->assertSame([], $resolved->customActions());
    }

    public function test_resolving_unregistered_key_throws(): void
    {
        $registry = new Registry();

        $this->expectException(ModuleNotFoundException::class);
        $registry->resolveBase('unknown');
    }
}
