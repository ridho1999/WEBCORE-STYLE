<?php

namespace CoreBank\Master\Tests\Modules\Base;

use CoreBank\Master\Modules\Base\TicketModule;
use CoreBank\Master\Modules\Base\Models\ReffTicket;
use CoreBank\Master\Tests\TestCase;

class TicketModuleTest extends TestCase
{
    public function test_declares_key_columns_and_slots(): void
    {
        $module = new TicketModule();

        $this->assertSame('ticket', $module->key());
        $this->assertSame(['ticket_id', 'keterangan', 'created_at'], array_column($module->columns(), 'key'));
        $this->assertSame(['header_actions', 'extra_columns', 'extra_filters'], array_keys($module->slots()));
    }

    public function test_base_query_targets_reff_ticket_table(): void
    {
        $this->assertSame('reff_ticket', (new TicketModule())->baseQuery()->getModel()->getTable());
    }

    public function test_declares_standard_actions_but_not_export_import(): void
    {
        $actions = (new TicketModule())->actions();

        $this->assertTrue($actions['create']);
        $this->assertTrue($actions['update']);
        $this->assertTrue($actions['delete']);
        $this->assertFalse($actions['export']);
        $this->assertFalse($actions['import']);
    }

    public function test_declares_form_fields_and_filters(): void
    {
        $module = new TicketModule();

        $this->assertSame(['ticket_id', 'keterangan'], array_column($module->formFields(), 'key'));
        $this->assertSame(['keterangan'], array_column($module->filters(), 'key'));
    }
}
