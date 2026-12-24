<?php

namespace CoreBank\Master\Tests\Modules\Base;

use CoreBank\Master\Modules\Base\BrandModule;
use CoreBank\Master\Modules\Base\Models\DeviceBrand;
use CoreBank\Master\Modules\Filters\FilterTypeRegistry;
use CoreBank\Master\Tests\TestCase;

class BrandModuleTest extends TestCase
{
    public function test_declares_key_columns_and_slots(): void
    {
        $module = new BrandModule();

        $this->assertSame('brand', $module->key());
        $this->assertSame(
            ['name', 'created_at'],
            array_column($module->columns(), 'key')
        );
        $this->assertSame(
            ['header_actions', 'extra_columns', 'extra_filters'],
            array_keys($module->slots())
        );
    }

    public function test_base_query_targets_device_brands_table(): void
    {
        $module = new BrandModule();

        $this->assertSame('device_brands', $module->baseQuery()->getModel()->getTable());
    }

    public function test_declares_standard_actions_but_not_export_import(): void
    {
        $actions = (new BrandModule())->actions();

        $this->assertTrue($actions['create']);
        $this->assertTrue($actions['update']);
        $this->assertTrue($actions['delete']);
        $this->assertFalse($actions['export']);
        $this->assertFalse($actions['import']);
    }

    public function test_declares_form_fields_and_filters(): void
    {
        $module = new BrandModule();

        $this->assertSame(['name'], array_column($module->formFields(), 'key'));
        $this->assertSame(['name'], array_column($module->filters(), 'key'));
    }

    public function test_form_field_name_is_required_and_unique(): void
    {
        $fields = array_column((new BrandModule())->formFields(), 'rules', 'key');

        $this->assertSame(['required', 'string', 'max:255', 'unique:device_brands,name'], $fields['name']);
    }

    public function test_name_filter_resolves_to_a_known_text_applier(): void
    {
        $filter = collect((new BrandModule())->filters())->firstWhere('key', 'name');

        $this->assertSame('text', $filter['type']);
        (new FilterTypeRegistry())->applierFor($filter['type']); // does not throw
        $this->addToAssertionCount(1);
    }

    public function test_created_brands_are_returned_by_base_query(): void
    {
        DeviceBrand::create(['name' => 'Ingenico']);
        DeviceBrand::create(['name' => 'Verifone']);

        $names = (new BrandModule())->baseQuery()->pluck('name')->all();

        $this->assertSame(['Ingenico', 'Verifone'], $names);
    }
}
