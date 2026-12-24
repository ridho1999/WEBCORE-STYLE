<?php

namespace CoreBank\Master\Tests\Modules\Base;

use CoreBank\Master\Modules\Base\Models\Role;
use CoreBank\Master\Modules\Base\RoleModule;
use CoreBank\Master\Modules\Filters\FilterTypeRegistry;
use CoreBank\Master\Tests\TestCase;

class RoleModuleTest extends TestCase
{
    public function test_declares_key_columns_and_slots(): void
    {
        $module = new RoleModule();

        $this->assertSame('role', $module->key());
        $this->assertSame(
            ['description', 'is_active', 'created_at'],
            array_column($module->columns(), 'key')
        );
        $this->assertSame(
            ['header_actions', 'extra_columns', 'extra_filters'],
            array_keys($module->slots())
        );
    }

    public function test_base_query_targets_roles_table(): void
    {
        $module = new RoleModule();

        $this->assertSame('roles', $module->baseQuery()->getModel()->getTable());
    }

    public function test_declares_standard_actions_but_not_export_import(): void
    {
        $actions = (new RoleModule())->actions();

        $this->assertTrue($actions['create']);
        $this->assertTrue($actions['update']);
        $this->assertTrue($actions['delete']);
        $this->assertFalse($actions['export']);
        $this->assertFalse($actions['import']);
    }

    public function test_declares_form_fields_and_filters(): void
    {
        $module = new RoleModule();

        $this->assertSame(['description', 'is_active'], array_column($module->formFields(), 'key'));
        $this->assertSame(['is_active'], array_column($module->filters(), 'key'));
    }

    public function test_form_field_rules(): void
    {
        $fields = array_column((new RoleModule())->formFields(), 'rules', 'key');

        $this->assertSame(['required', 'string', 'max:255'], $fields['description']);
        $this->assertSame(['required', 'boolean'], $fields['is_active']);
    }

    public function test_is_active_filter_resolves_to_a_known_select_applier(): void
    {
        $filter = collect((new RoleModule())->filters())->firstWhere('key', 'is_active');

        $this->assertSame('select', $filter['type']);
        (new FilterTypeRegistry())->applierFor($filter['type']); // does not throw
        $this->addToAssertionCount(1);
    }

    public function test_created_roles_are_returned_by_base_query(): void
    {
        Role::create(['description' => 'Admin', 'is_active' => true]);
        Role::create(['description' => 'Teller', 'is_active' => false]);

        $descriptions = (new RoleModule())->baseQuery()->pluck('description')->all();

        $this->assertSame(['Admin', 'Teller'], $descriptions);
    }
}
