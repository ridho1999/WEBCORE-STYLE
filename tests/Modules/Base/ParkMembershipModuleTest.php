<?php

namespace CoreBank\Master\Tests\Modules\Base;

use CoreBank\Master\Modules\Base\ParkMembershipModule;
use CoreBank\Master\Modules\Base\Models\ParkMembership;
use CoreBank\Master\Tests\TestCase;

class ParkMembershipModuleTest extends TestCase
{
    public function test_declares_key_columns_and_slots(): void
    {
        $module = new ParkMembershipModule();

        $this->assertSame('park_membership', $module->key());
        $this->assertSame(['member_name', 'membership_period_id', 'created_at'], array_column($module->columns(), 'key'));
        $this->assertSame(['header_actions', 'extra_columns', 'extra_filters'], array_keys($module->slots()));
    }

    public function test_base_query_targets_park_membership_table(): void
    {
        $this->assertSame('park_membership', (new ParkMembershipModule())->baseQuery()->getModel()->getTable());
    }

    public function test_declares_standard_actions_but_not_export_import(): void
    {
        $actions = (new ParkMembershipModule())->actions();

        $this->assertTrue($actions['create']);
        $this->assertTrue($actions['update']);
        $this->assertTrue($actions['delete']);
        $this->assertFalse($actions['export']);
        $this->assertFalse($actions['import']);
    }

    public function test_declares_form_fields_and_filters(): void
    {
        $module = new ParkMembershipModule();

        $this->assertSame(['member_name', 'membership_period_id'], array_column($module->formFields(), 'key'));
        $this->assertSame(['member_name', 'membership_period_id'], array_column($module->filters(), 'key'));
    }
}
