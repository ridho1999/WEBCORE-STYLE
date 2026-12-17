<?php

namespace CoreBank\Master\Tests\Modules\Base;

use CoreBank\Master\Modules\Base\MerchantModule;
use CoreBank\Master\Tests\TestCase;
use Illuminate\Support\Facades\DB;

class MerchantModuleTest extends TestCase
{
    public function test_declares_key_columns_and_slots(): void
    {
        $module = new MerchantModule();

        $this->assertSame('merchant', $module->key());
        $this->assertSame(
            ['mid', 'name', 'status', 'created_at'],
            array_column($module->columns(), 'key')
        );
        $this->assertSame(
            ['header_actions', 'extra_columns', 'extra_filters'],
            array_keys($module->slots())
        );
    }

    public function test_base_query_targets_merchants_table(): void
    {
        $module = new MerchantModule();

        $this->assertSame('merchants', $module->baseQuery()->getModel()->getTable());
    }

    public function test_base_query_excludes_soft_deleted_rows(): void
    {
        $module = new MerchantModule();

        DB::table('merchants')->insert([
            ['mid' => 'M1', 'name' => 'Toko Hidup', 'status' => 'active', 'created_at' => now(), 'updated_at' => now(), 'deleted_at' => null],
            ['mid' => 'M2', 'name' => 'Toko Terhapus', 'status' => 'active', 'created_at' => now(), 'updated_at' => now(), 'deleted_at' => now()],
        ]);

        $mids = $module->baseQuery()->pluck('mid')->all();

        $this->assertSame(['M1'], $mids);
    }

    public function test_declares_standard_actions_enabled_by_default(): void
    {
        $module = new MerchantModule();

        $this->assertSame(
            ['create' => true, 'update' => true, 'delete' => true, 'export' => true, 'import' => true],
            $module->actions()
        );
    }

    public function test_declares_form_fields_and_filters(): void
    {
        $module = new MerchantModule();

        $this->assertSame(['mid', 'name', 'status'], array_column($module->formFields(), 'key'));
        $this->assertSame(['status', 'created_at'], array_column($module->filters(), 'key'));
    }

    public function test_form_fields_declare_validation_rules(): void
    {
        $fields = array_column((new MerchantModule())->formFields(), 'rules', 'key');

        $this->assertSame(['required', 'string', 'max:255', 'unique:merchants,mid'], $fields['mid']);
        $this->assertSame(['required', 'string', 'max:255'], $fields['name']);
        $this->assertSame(['required', 'in:active,inactive'], $fields['status']);
    }
}
