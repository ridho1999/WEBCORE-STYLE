<?php

namespace CoreBank\Master\Tests\Modules\Base;

use CoreBank\Master\Modules\Base\WasteMemberModule;
use CoreBank\Master\Modules\Base\Models\WasteMember;
use CoreBank\Master\Tests\TestCase;

class WasteMemberModuleTest extends TestCase
{
    public function test_declares_key_columns_and_slots(): void
    {
        $module = new WasteMemberModule();

        $this->assertSame('waste_member', $module->key());
        $this->assertSame(['member_nm', 'member_kd', 'mid', 'created_at'], array_column($module->columns(), 'key'));
        $this->assertSame(['header_actions', 'extra_columns', 'extra_filters'], array_keys($module->slots()));
    }

    public function test_base_query_targets_waste_member_table(): void
    {
        $this->assertSame('waste_member', (new WasteMemberModule())->baseQuery()->getModel()->getTable());
    }

    public function test_declares_standard_actions_but_not_export_import(): void
    {
        $actions = (new WasteMemberModule())->actions();

        $this->assertTrue($actions['create']);
        $this->assertTrue($actions['update']);
        $this->assertTrue($actions['delete']);
        $this->assertFalse($actions['export']);
        $this->assertFalse($actions['import']);
    }

    public function test_declares_form_fields_and_filters(): void
    {
        $module = new WasteMemberModule();

        $this->assertSame(['member_nm', 'member_kd', 'mid'], array_column($module->formFields(), 'key'));
        $this->assertSame(['member_nm', 'mid'], array_column($module->filters(), 'key'));
    }
}
