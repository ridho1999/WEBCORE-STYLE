<?php

namespace CoreBank\Master\Tests\Modules\Base;

use CoreBank\Master\Modules\Base\MerchantCloseModule;
use CoreBank\Master\Modules\Base\Models\Merchant;
use CoreBank\Master\Tests\TestCase;

class MerchantCloseModuleTest extends TestCase
{
    public function test_key_and_actions_are_read_only(): void
    {
        $module = new MerchantCloseModule();

        $this->assertSame('merchant_close', $module->key());
        $this->assertSame([
            'create' => false, 'update' => false, 'delete' => false, 'export' => false, 'import' => false,
        ], $module->actions());
    }

    public function test_only_lists_merchants_with_inactive_status(): void
    {
        Merchant::create(['mid' => 'MID-OPEN', 'name' => 'Toko Buka', 'status' => 'active']);
        Merchant::create(['mid' => 'MID-CLOSED', 'name' => 'Toko Tutup', 'status' => 'inactive', 'close_reason' => 'Pindah lokasi']);

        $rows = (new MerchantCloseModule())->baseQuery()->get();

        $this->assertCount(1, $rows);
        $this->assertSame('MID-CLOSED', $rows->first()->mid);
        $this->assertSame('Pindah lokasi', $rows->first()->close_reason);
    }
}
