<?php

namespace CoreBank\Master\Tests\Modules\Base;

use CoreBank\Master\Modules\Base\PenaltyParkModule;
use CoreBank\Master\Modules\Base\Models\ReffPenalty;
use CoreBank\Master\Modules\Base\Models\ReffRetribution;
use CoreBank\Master\Tests\TestCase;

class PenaltyParkModuleTest extends TestCase
{
    public function test_declares_key_columns_and_slots(): void
    {
        $module = new PenaltyParkModule();

        $this->assertSame('penalty_park', $module->key());
        $this->assertSame(
            ['retribution_name', 'kode_cabang', 'is_percentage', 'amount', 'percentage', 'is_active'],
            array_column($module->columns(), 'key')
        );
        $this->assertSame(['header_actions', 'extra_columns', 'extra_filters'], array_keys($module->slots()));
    }

    public function test_declares_standard_actions_but_not_export_import(): void
    {
        $actions = (new PenaltyParkModule())->actions();

        $this->assertTrue($actions['create']);
        $this->assertTrue($actions['update']);
        $this->assertTrue($actions['delete']);
        $this->assertFalse($actions['export']);
        $this->assertFalse($actions['import']);
    }

    public function test_base_query_only_includes_retribution_id_1(): void
    {
        // Urutan insert SENGAJA parkir dulu (id=1) -- lihat catatan di
        // PenaltyModuleTest tentang konvensi id mentah 1=parkir, 2/3=umum/hewan.
        $parkir = ReffRetribution::create(['name' => 'Retribusi Parkir']);
        $umum = ReffRetribution::create(['name' => 'Retribusi Umum']);

        ReffPenalty::create(['retribution_id' => $umum->id, 'amount' => 10000, 'is_percentage' => false]);
        ReffPenalty::create(['retribution_id' => $parkir->id, 'amount' => 5000, 'is_percentage' => false]);

        $rows = (new PenaltyParkModule())->baseQuery()->get();

        $this->assertCount(1, $rows);
        $this->assertSame($parkir->id, $rows->first()->retribution_id);
    }
}
