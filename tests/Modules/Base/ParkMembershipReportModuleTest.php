<?php

namespace CoreBank\Master\Tests\Modules\Base;

use CoreBank\Master\Modules\Base\Models\ParkMembership;
use CoreBank\Master\Modules\Base\ParkMembershipReportModule;
use CoreBank\Master\Tests\TestCase;
use Illuminate\Support\Facades\DB;

class ParkMembershipReportModuleTest extends TestCase
{
    public function test_declares_key_and_no_write_actions(): void
    {
        $module = new ParkMembershipReportModule();

        $this->assertSame('laporan_park_membership', $module->key());
        $this->assertSame(
            ['create' => false, 'update' => false, 'delete' => false, 'export' => false, 'import' => false],
            $module->actions(),
        );
    }

    public function test_joins_membership_and_builds_period_desc_from_period_count(): void
    {
        DB::table('merchants')->insert([
            'mid' => 'MID-1', 'name' => 'Toko Parkir A', 'status' => 'active',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('park_membership_period')->insert([
            'period_count' => 3, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $periodId = DB::table('park_membership_period')->where('period_count', 3)->value('id');

        $member = ParkMembership::create([
            'member_name' => 'Budi Pelanggan', 'membership_period_id' => $periodId,
        ]);

        DB::table('park_transaction')->insert([
            'transaction_id' => 'PARK-M-1', 'mid' => 'MID-1', 'tid' => 'TID-1',
            'member_id' => $member->id, 'amount' => 20000,
            'transaction_time' => now(), 'transaction_status_id' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $row = (new ParkMembershipReportModule())->baseQuery()->first();

        $this->assertSame('Budi Pelanggan', $row->member_name);
        $this->assertSame('3 Bulan', $row->period_desc);
    }
}
