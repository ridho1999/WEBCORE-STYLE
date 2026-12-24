<?php

namespace CoreBank\Master\Tests\Modules\Base;

use CoreBank\Master\Modules\Base\Models\BusinessType;
use CoreBank\Master\Modules\Base\Models\BusinessTypeTax;
use CoreBank\Master\Modules\Base\PajakModule;
use CoreBank\Master\Modules\Filters\FilterTypeRegistry;
use CoreBank\Master\Tests\TestCase;

class PajakModuleTest extends TestCase
{
    public function test_declares_key_columns_and_slots(): void
    {
        $module = new PajakModule();

        $this->assertSame('pajak', $module->key());
        $this->assertSame(['business_type_name', 'tax_prs100', 'status', 'created_at'], array_column($module->columns(), 'key'));
        $this->assertSame(['header_actions', 'extra_columns', 'extra_filters'], array_keys($module->slots()));
    }

    public function test_base_query_targets_reff_business_type_tax_table(): void
    {
        $this->assertSame('reff_business_type_tax', (new PajakModule())->baseQuery()->getModel()->getTable());
    }

    public function test_declares_standard_actions_but_not_export_import(): void
    {
        $actions = (new PajakModule())->actions();

        $this->assertTrue($actions['create']);
        $this->assertTrue($actions['update']);
        $this->assertTrue($actions['delete']);
        $this->assertFalse($actions['export']);
        $this->assertFalse($actions['import']);
    }

    public function test_declares_form_fields_and_filters(): void
    {
        $module = new PajakModule();

        $this->assertSame(['business_type_id', 'tax_prs100', 'status'], array_column($module->formFields(), 'key'));
        $this->assertSame(['business_type_id', 'status'], array_column($module->filters(), 'key'));
    }

    public function test_business_type_id_is_required_and_sourced_from_business_type_table(): void
    {
        BusinessType::create(['name' => 'Retail', 'percentage' => 1.5]);

        $fields = array_column((new PajakModule())->formFields(), null, 'key');

        $this->assertSame(['required', 'exists:reff_business_type,id'], $fields['business_type_id']['rules']);
        $this->assertContains(
            'Retail',
            array_values(app(FilterTypeRegistry::class)->resolveSource($fields['business_type_id']['source'])),
        );
    }

    public function test_created_rows_are_returned_by_base_query(): void
    {
        $businessType = BusinessType::create(['name' => 'Retail', 'percentage' => 1.5]);
        BusinessTypeTax::create(['business_type_id' => $businessType->id, 'tax_prs100' => 5.0, 'status' => true]);

        $row = (new PajakModule())->baseQuery()->first();

        $this->assertSame('Retail', $row->business_type_name);
    }
}
