<?php

namespace CoreBank\Master\Tests\Modules\Base;

use CoreBank\Master\Modules\Base\MembershipPeriodModule;
use CoreBank\Master\Modules\Base\Models\MembershipPeriod;
use CoreBank\Master\Tests\TestCase;

class MembershipPeriodModuleTest extends TestCase
{
    public function test_declares_key_columns_and_slots(): void
    {
        $module = new MembershipPeriodModule();

        $this->assertSame('membership_period', $module->key());
        $this->assertSame(['period_count', 'is_active', 'created_at'], array_column($module->columns(), 'key'));
        $this->assertSame(['header_actions', 'extra_columns', 'extra_filters'], array_keys($module->slots()));
    }

    public function test_base_query_targets_park_membership_period_table(): void
    {
        $this->assertSame('park_membership_period', (new MembershipPeriodModule())->baseQuery()->getModel()->getTable());
    }

    public function test_declares_standard_actions_but_not_export_import(): void
    {
        $actions = (new MembershipPeriodModule())->actions();

        $this->assertTrue($actions['create']);
        $this->assertTrue($actions['update']);
        $this->assertTrue($actions['delete']);
        $this->assertFalse($actions['export']);
        $this->assertFalse($actions['import']);
    }

    public function test_declares_form_fields_and_filters(): void
    {
        $module = new MembershipPeriodModule();

        $this->assertSame(['period_count', 'is_active'], array_column($module->formFields(), 'key'));
        $this->assertSame(['is_active'], array_column($module->filters(), 'key'));
    }

    public function test_created_rows_are_returned_by_base_query(): void
    {
        MembershipPeriod::create(['period_count' => 1, 'is_active' => true]);
        MembershipPeriod::create(['period_count' => 12, 'is_active' => true]);

        $counts = (new MembershipPeriodModule())->baseQuery()->orderBy('id')->pluck('period_count')->all();

        $this->assertSame([1, 12], $counts);
    }
}
