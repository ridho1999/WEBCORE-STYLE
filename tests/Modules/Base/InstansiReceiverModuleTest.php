<?php

namespace CoreBank\Master\Tests\Modules\Base;

use CoreBank\Master\Modules\Base\InstansiReceiverModule;
use CoreBank\Master\Modules\Base\Models\InstansiReceiver;
use CoreBank\Master\Tests\TestCase;

class InstansiReceiverModuleTest extends TestCase
{
    public function test_declares_key_columns_and_slots(): void
    {
        $module = new InstansiReceiverModule();

        $this->assertSame('instansi_receiver', $module->key());
        $this->assertSame(['instansi_receiver_name', 'account_receiver', 'account_no', 'created_at'], array_column($module->columns(), 'key'));
        $this->assertSame(['header_actions', 'extra_columns', 'extra_filters'], array_keys($module->slots()));
    }

    public function test_base_query_targets_reff_instansi_receiver_table(): void
    {
        $this->assertSame('reff_instansi_receiver', (new InstansiReceiverModule())->baseQuery()->getModel()->getTable());
    }

    public function test_declares_standard_actions_but_not_export_import(): void
    {
        $actions = (new InstansiReceiverModule())->actions();

        $this->assertTrue($actions['create']);
        $this->assertTrue($actions['update']);
        $this->assertTrue($actions['delete']);
        $this->assertFalse($actions['export']);
        $this->assertFalse($actions['import']);
    }

    public function test_declares_form_fields_and_filters(): void
    {
        $module = new InstansiReceiverModule();

        $this->assertSame(['instansi_receiver_name', 'account_receiver', 'account_no'], array_column($module->formFields(), 'key'));
        $this->assertSame(['instansi_receiver_name'], array_column($module->filters(), 'key'));
    }

    public function test_account_fields_are_nullable(): void
    {
        $fields = array_column((new InstansiReceiverModule())->formFields(), 'rules', 'key');

        $this->assertSame(['nullable', 'string', 'max:255'], $fields['account_receiver']);
        $this->assertSame(['nullable', 'string', 'max:50'], $fields['account_no']);
    }

    public function test_created_rows_are_returned_by_base_query(): void
    {
        InstansiReceiver::create(['instansi_receiver_name' => 'Dinas Perhubungan']);
        InstansiReceiver::create(['instansi_receiver_name' => 'Dinas Lingkungan Hidup', 'account_receiver' => 'DLH Kota', 'account_no' => '1234567890']);

        $names = (new InstansiReceiverModule())->baseQuery()->orderBy('id')->pluck('instansi_receiver_name')->all();

        $this->assertSame(['Dinas Perhubungan', 'Dinas Lingkungan Hidup'], $names);
    }
}
