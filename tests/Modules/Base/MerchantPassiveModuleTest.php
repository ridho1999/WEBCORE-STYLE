<?php

namespace CoreBank\Master\Tests\Modules\Base;

use CoreBank\Master\Modules\Base\MerchantPassiveModule;
use CoreBank\Master\Modules\Base\Models\Merchant;
use CoreBank\Master\Tests\TestCase;
use Illuminate\Support\Facades\DB;

class MerchantPassiveModuleTest extends TestCase
{
    public function test_key_and_actions_are_read_only(): void
    {
        $module = new MerchantPassiveModule();

        $this->assertSame('merchant_passive', $module->key());
        $this->assertSame([
            'create' => false, 'update' => false, 'delete' => false, 'export' => false, 'import' => false,
        ], $module->actions());
    }

    public function test_lists_active_merchants_with_no_recent_activity(): void
    {
        // Passive: active status, last transaction 4 months ago.
        Merchant::create(['mid' => 'MID-PASSIVE', 'name' => 'Toko Pasif', 'status' => 'active', 'created_at' => now()->subYear()]);
        DB::table('transaction')->insert([
            'transaction_id' => 'TRX-OLD', 'mid' => 'MID-PASSIVE',
            'transaction_time' => now()->subMonths(4), 'created_at' => now(), 'updated_at' => now(),
        ]);

        // Not passive: recent transaction.
        Merchant::create(['mid' => 'MID-ACTIVE', 'name' => 'Toko Aktif', 'status' => 'active', 'created_at' => now()->subYear()]);
        DB::table('transaction')->insert([
            'transaction_id' => 'TRX-NEW', 'mid' => 'MID-ACTIVE',
            'transaction_time' => now()->subDays(2), 'created_at' => now(), 'updated_at' => now(),
        ]);

        // Not passive: closed merchant (status inactive) is out of scope regardless of activity.
        Merchant::create(['mid' => 'MID-CLOSED', 'name' => 'Toko Tutup', 'status' => 'inactive', 'created_at' => now()->subYear()]);

        // Passive: no transaction ever, and created more than 3 months ago.
        Merchant::create(['mid' => 'MID-NEVER', 'name' => 'Toko Baru Sepi', 'status' => 'active', 'created_at' => now()->subMonths(5)]);

        // Not passive: reopened recently, even though last transaction is old.
        Merchant::create([
            'mid' => 'MID-REOPENED', 'name' => 'Toko Dibuka Lagi', 'status' => 'active',
            'created_at' => now()->subYear(), 'reopen_at' => now()->subDays(1),
        ]);
        DB::table('transaction')->insert([
            'transaction_id' => 'TRX-REOPENED-OLD', 'mid' => 'MID-REOPENED',
            'transaction_time' => now()->subMonths(6), 'created_at' => now(), 'updated_at' => now(),
        ]);

        $mids = (new MerchantPassiveModule())->baseQuery()->get()->pluck('mid')->all();

        $this->assertContains('MID-PASSIVE', $mids);
        $this->assertContains('MID-NEVER', $mids);
        $this->assertNotContains('MID-ACTIVE', $mids);
        $this->assertNotContains('MID-CLOSED', $mids);
        $this->assertNotContains('MID-REOPENED', $mids);
    }
}
