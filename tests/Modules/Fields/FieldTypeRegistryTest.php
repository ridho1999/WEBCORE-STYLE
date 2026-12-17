<?php

namespace CoreBank\Master\Tests\Modules\Fields;

use CoreBank\Master\Modules\Fields\Exceptions\UnknownFieldTypeException;
use CoreBank\Master\Modules\Fields\FieldTypeRegistry;
use CoreBank\Master\Tests\TestCase;

class FieldTypeRegistryTest extends TestCase
{
    public function test_resolves_view_for_known_type(): void
    {
        $this->assertSame('master::fields.select', (new FieldTypeRegistry())->viewFor('select'));
    }

    public function test_unknown_type_throws(): void
    {
        $this->expectException(UnknownFieldTypeException::class);

        (new FieldTypeRegistry())->viewFor('does-not-exist');
    }
}
