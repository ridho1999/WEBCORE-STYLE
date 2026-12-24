<?php

namespace CoreBank\Master\Tests\Modules\Base;

use CoreBank\Master\Modules\Base\Models\ReasonBilling;
use CoreBank\Master\Modules\Base\ReasonBillingWaiverModule;
use CoreBank\Master\Tests\TestCase;

class ReasonBillingWaiverModuleTest extends TestCase
{
    public function test_declares_key_columns_and_slots(): void
    {
        $module = new ReasonBillingWaiverModule();

        $this->assertSame('reason_billing_waiver', $module->key());
        $this->assertSame(['reason_waiver', 'is_active', 'created_at'], array_column($module->columns(), 'key'));
        $this->assertSame(['header_actions', 'extra_columns', 'extra_filters'], array_keys($module->slots()));
    }

    public function test_base_query_targets_reff_reason_billing_table(): void
    {
        $this->assertSame('reff_reason_billing', (new ReasonBillingWaiverModule())->baseQuery()->getModel()->getTable());
    }

    public function test_declares_standard_actions_but_not_export_import(): void
    {
        $actions = (new ReasonBillingWaiverModule())->actions();

        $this->assertTrue($actions['create']);
        $this->assertTrue($actions['update']);
        $this->assertTrue($actions['delete']);
        $this->assertFalse($actions['export']);
        $this->assertFalse($actions['import']);
    }

    public function test_declares_form_fields_and_filters(): void
    {
        $module = new ReasonBillingWaiverModule();

        $this->assertSame(['reason_waiver', 'is_active'], array_column($module->formFields(), 'key'));
        $this->assertSame(['reason_waiver', 'is_active'], array_column($module->filters(), 'key'));
    }

    public function test_created_rows_are_returned_by_base_query(): void
    {
        ReasonBilling::create(['reason_waiver' => 'Kesalahan Sistem', 'is_active' => true]);
        ReasonBilling::create(['reason_waiver' => 'Komplain Nasabah', 'is_active' => true]);

        $reasons = (new ReasonBillingWaiverModule())->baseQuery()->orderBy('id')->pluck('reason_waiver')->all();

        $this->assertSame(['Kesalahan Sistem', 'Komplain Nasabah'], $reasons);
    }
}
