<?php

namespace CoreBank\Master\Tests\Modules\Base;

use CoreBank\Master\Modules\Base\Models\ReasonMerchant;
use CoreBank\Master\Modules\Base\ReasonMerchantModule;
use CoreBank\Master\Tests\TestCase;

class ReasonMerchantModuleTest extends TestCase
{
    public function test_declares_key_columns_and_slots(): void
    {
        $module = new ReasonMerchantModule();

        $this->assertSame('reason_merchant', $module->key());
        $this->assertSame(['reason', 'type', 'is_active', 'created_at'], array_column($module->columns(), 'key'));
        $this->assertSame(['header_actions', 'extra_columns', 'extra_filters'], array_keys($module->slots()));
    }

    public function test_base_query_targets_reff_reason_merchant_table(): void
    {
        $this->assertSame('reff_reason_merchant', (new ReasonMerchantModule())->baseQuery()->getModel()->getTable());
    }

    public function test_declares_standard_actions_but_not_export_import(): void
    {
        $actions = (new ReasonMerchantModule())->actions();

        $this->assertTrue($actions['create']);
        $this->assertTrue($actions['update']);
        $this->assertTrue($actions['delete']);
        $this->assertFalse($actions['export']);
        $this->assertFalse($actions['import']);
    }

    public function test_declares_form_fields_and_filters(): void
    {
        $module = new ReasonMerchantModule();

        $this->assertSame(['reason', 'type', 'is_active'], array_column($module->formFields(), 'key'));
        $this->assertSame(['reason', 'type', 'is_active'], array_column($module->filters(), 'key'));
    }

    public function test_type_field_only_allows_open_or_close(): void
    {
        $fields = array_column((new ReasonMerchantModule())->formFields(), 'rules', 'key');

        $this->assertSame(['required', 'in:open,close'], $fields['type']);
    }

    public function test_created_rows_for_both_types_are_returned_by_base_query(): void
    {
        ReasonMerchant::create(['reason' => 'Renovasi', 'type' => 'close', 'is_active' => true]);
        ReasonMerchant::create(['reason' => 'Buka Cabang Baru', 'type' => 'open', 'is_active' => true]);

        $reasons = (new ReasonMerchantModule())->baseQuery()->orderBy('id')->pluck('reason')->all();

        $this->assertSame(['Renovasi', 'Buka Cabang Baru'], $reasons);
    }
}
