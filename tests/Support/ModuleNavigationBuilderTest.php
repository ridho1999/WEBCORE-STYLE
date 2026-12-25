<?php

namespace CoreBank\Master\Tests\Support;

use CoreBank\Master\Support\ModuleNavigationBuilder;
use CoreBank\Master\Tests\TestCase;
use Illuminate\Support\Facades\DB;

class ModuleNavigationBuilderTest extends TestCase
{
    private function activate(string $bankCode, string $role, string $moduleKey): void
    {
        DB::table('tenant_feature_flags')->insert([
            'module_key' => $moduleKey,
            'active' => true,
            'activated_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('menu_permissions')->insert([
            'bank_code' => $bankCode,
            'role' => $role,
            'module_key' => $moduleKey,
            'allowed' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_only_includes_modules_that_are_both_feature_active_and_permission_allowed(): void
    {
        $this->activate('demo', 'admin', 'merchant');

        // 'device' is feature-active but not permission-allowed for this role.
        DB::table('tenant_feature_flags')->insert([
            'module_key' => 'device',
            'active' => true,
            'activated_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $items = app(ModuleNavigationBuilder::class)->build('demo', 'admin');

        $keys = array_column($items, 'key');
        $this->assertContains('merchant', $keys);
        $this->assertNotContains('device', $keys);
        $this->assertNotContains('brand', $keys);
    }

    public function test_items_carry_a_human_label_and_a_resolvable_url(): void
    {
        $this->activate('demo', 'admin', 'business_type');

        $items = app(ModuleNavigationBuilder::class)->build('demo', 'admin');

        $item = collect($items)->firstWhere('key', 'business_type');
        $this->assertNotNull($item);
        $this->assertSame('Business Type', $item['label']);
        $this->assertSame(route('master.modules.business_type'), $item['url']);
    }

    public function test_items_are_sorted_alphabetically_by_key(): void
    {
        $this->activate('demo', 'admin', 'merchant');
        $this->activate('demo', 'admin', 'brand');

        $items = app(ModuleNavigationBuilder::class)->build('demo', 'admin');

        $this->assertSame(['brand', 'merchant'], array_column($items, 'key'));
    }

    public function test_only_four_queries_run_regardless_of_the_number_of_registered_modules(): void
    {
        $this->activate('demo', 'admin', 'merchant');

        $queryCount = 0;
        DB::listen(function () use (&$queryCount): void {
            $queryCount++;
        });

        app(ModuleNavigationBuilder::class)->build('demo', 'admin');

        // One bulk query against tenant_feature_flags, one against
        // menu_permissions for the 70+ registered modules, plus one
        // isActive() check per Samsat dashboard key (a small FIXED list of
        // 2, not one per registered module) — never one exists() query per
        // registered module (70+ modules would mean 140+ queries otherwise).
        $this->assertSame(4, $queryCount);
    }

    public function test_includes_the_samsat_dashboards_when_active_and_allowed(): void
    {
        $this->activate('demo', 'admin', 'samsat_rekonsiliasi_dana');
        $this->activate('demo', 'admin', 'samsat_slip_deposit');

        $items = app(ModuleNavigationBuilder::class)->build('demo', 'admin');

        $keys = array_column($items, 'key');
        $this->assertContains('samsat_rekonsiliasi_dana', $keys);
        $this->assertContains('samsat_slip_deposit', $keys);

        $item = collect($items)->firstWhere('key', 'samsat_rekonsiliasi_dana');
        $this->assertSame(route('master.samsat.fund-remittance.page'), $item['url']);
    }

    public function test_omits_the_samsat_dashboards_when_not_allowed(): void
    {
        $items = app(ModuleNavigationBuilder::class)->build('demo', 'admin');

        $keys = array_column($items, 'key');
        $this->assertNotContains('samsat_rekonsiliasi_dana', $keys);
        $this->assertNotContains('samsat_slip_deposit', $keys);
    }
}
