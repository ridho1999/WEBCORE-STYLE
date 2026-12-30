<?php

namespace CoreBank\Master\Tests\Modules\Base;

use CoreBank\Master\Modules\Base\SelfAssessmentModule;
use CoreBank\Master\Modules\Base\Models\ReffSelfAssessmentWhitelist;
use CoreBank\Master\Tests\TestCase;

class SelfAssessmentModuleTest extends TestCase
{
    public function test_declares_key_columns_and_slots(): void
    {
        $module = new SelfAssessmentModule();

        $this->assertSame('self_assessment', $module->key());
        $this->assertSame(
            ['kota_name', 'mid', 'is_market_active', 'is_waste_active'],
            array_column($module->columns(), 'key')
        );
        $this->assertSame(['header_actions', 'extra_columns', 'extra_filters'], array_keys($module->slots()));
    }

    public function test_declares_standard_actions_but_not_export_import(): void
    {
        $actions = (new SelfAssessmentModule())->actions();

        $this->assertTrue($actions['create']);
        $this->assertTrue($actions['update']);
        $this->assertTrue($actions['delete']);
        $this->assertFalse($actions['export']);
        $this->assertFalse($actions['import']);
    }

    public function test_base_query_targets_whitelist_table(): void
    {
        $this->assertSame(
            'reff_self_assessment_whitelist',
            (new SelfAssessmentModule())->baseQuery()->getModel()->getTable()
        );
    }

    public function test_round_trips_a_whitelist_row(): void
    {
        ReffSelfAssessmentWhitelist::create([
            'mid' => 'MID-001', 'is_market_active' => true, 'is_waste_active' => false,
        ]);

        $row = (new SelfAssessmentModule())->baseQuery()->first();

        $this->assertSame('MID-001', $row->mid);
        $this->assertTrue((bool) $row->is_market_active);
        $this->assertFalse((bool) $row->is_waste_active);
    }
}
