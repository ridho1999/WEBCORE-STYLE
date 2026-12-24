<?php

namespace CoreBank\Master\Tests\Modules\Base;

use CoreBank\Master\Modules\Base\StatusTrxReportModule;
use CoreBank\Master\Tests\TestCase;
use Illuminate\Support\Facades\DB;

class StatusTrxReportModuleTest extends TestCase
{
    public function test_key_and_actions(): void
    {
        $module = new StatusTrxReportModule();

        $this->assertSame('laporan_status_trx', $module->key());
        $this->assertSame([
            'create' => false,
            'update' => false,
            'delete' => false,
            'export' => false,
            'import' => false,
        ], $module->actions());
    }

    public function test_computes_frequency_and_percentage_per_response_code(): void
    {
        DB::table('responsecode')->insert([
            ['service_id' => '0', 'response_uid' => 1, 'lang' => 'id', 'response_desc' => 'Sukses',
                'created_at' => now(), 'updated_at' => now()],
            ['service_id' => '0', 'response_uid' => 99, 'lang' => 'id', 'response_desc' => 'Gagal',
                'created_at' => now(), 'updated_at' => now()],
            // service_id lain -- tidak boleh ikut terhitung (WHERE service_id='0')
            ['service_id' => '1', 'response_uid' => 1, 'lang' => 'id', 'response_desc' => 'Lainnya',
                'created_at' => now(), 'updated_at' => now()],
        ]);

        DB::table('event')->insert([
            ['response_uid' => 1, 'crtdt' => now(), 'created_at' => now(), 'updated_at' => now()],
            ['response_uid' => 1, 'crtdt' => now(), 'created_at' => now(), 'updated_at' => now()],
            ['response_uid' => 1, 'crtdt' => now(), 'created_at' => now(), 'updated_at' => now()],
            ['response_uid' => 99, 'crtdt' => now(), 'created_at' => now(), 'updated_at' => now()],
        ]);

        $rows = (new StatusTrxReportModule())->baseQuery()->orderBy('id')->get();

        $this->assertCount(2, $rows);

        $success = $rows->firstWhere('id', 1);
        $this->assertSame('Sukses', $success->msg);
        $this->assertSame(3, (int) $success->frek);
        $this->assertSame(75.0, (float) $success->presentase);

        $failed = $rows->firstWhere('id', 99);
        $this->assertSame('Gagal', $failed->msg);
        $this->assertSame(1, (int) $failed->frek);
        $this->assertSame(25.0, (float) $failed->presentase);
    }
}
