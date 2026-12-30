<?php

namespace CoreBank\Master\Tests\Modules\Base;

use CoreBank\Master\Modules\Base\PenaltyModule;
use CoreBank\Master\Modules\Base\Models\ReffPenalty;
use CoreBank\Master\Modules\Base\Models\ReffRetribution;
use CoreBank\Master\Tests\TestCase;

class PenaltyModuleTest extends TestCase
{
    public function test_declares_key_columns_and_slots(): void
    {
        $module = new PenaltyModule();

        $this->assertSame('penalty', $module->key());
        $this->assertSame(
            ['retribution_name', 'kode_cabang', 'is_percentage', 'amount', 'percentage', 'is_active'],
            array_column($module->columns(), 'key')
        );
        $this->assertSame(['header_actions', 'extra_columns', 'extra_filters'], array_keys($module->slots()));
    }

    public function test_declares_standard_actions_but_not_export_import(): void
    {
        $actions = (new PenaltyModule())->actions();

        $this->assertTrue($actions['create']);
        $this->assertTrue($actions['update']);
        $this->assertTrue($actions['delete']);
        $this->assertFalse($actions['export']);
        $this->assertFalse($actions['import']);
    }

    public function test_base_query_only_includes_retribution_ids_2_and_3(): void
    {
        // Urutan insert SENGAJA parkir dulu (id=1), lalu umum (id=2), hewan
        // (id=3) -- PenaltyModule/PenaltyParkModule membedakan kategori
        // lewat retribution_id MENTAH (1=parkir, 2/3=umum/hewan), persis
        // konvensi BasePenaltyReport/BasePenaltyParkReport di project lama.
        // Baris reff_retribution HARUS diseed bank admin dalam urutan ini.
        $parkir = ReffRetribution::create(['name' => 'Retribusi Parkir']);
        $umum = ReffRetribution::create(['name' => 'Retribusi Umum']);
        $hewan = ReffRetribution::create(['name' => 'Retribusi Hewan']);

        ReffPenalty::create(['retribution_id' => $umum->id, 'amount' => 10000, 'is_percentage' => false]);
        ReffPenalty::create(['retribution_id' => $hewan->id, 'amount' => 20000, 'is_percentage' => false]);
        ReffPenalty::create(['retribution_id' => $parkir->id, 'amount' => 5000, 'is_percentage' => false]);

        $rows = (new PenaltyModule())->baseQuery()->get();

        $this->assertCount(2, $rows);
        $this->assertFalse($rows->contains('retribution_id', $parkir->id));
    }
}
