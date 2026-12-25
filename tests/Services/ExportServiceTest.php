<?php

namespace CoreBank\Master\Tests\Services;

use CoreBank\Master\Modules\Base\Models\Merchant;
use CoreBank\Master\Modules\Base\MerchantModule;
use CoreBank\Master\Modules\Exceptions\ActionNotEnabledException;
use CoreBank\Master\Services\ExportService;
use CoreBank\Master\Tests\TestCase;
use Illuminate\Support\Facades\DB;

class ExportServiceTest extends TestCase
{
    /**
     * MerchantModule asli (Task 2) tidak mencantumkan 'nik' di columns() —
     * subclass anonim ini menambahkannya supaya kolom sensitif benar-benar
     * ikut diekspor dan bisa dibuktikan termasker, bukan cuma "tidak ada
     * kolom sensitif di export ini sama sekali".
     */
    private function moduleWithNikColumn(): MerchantModule
    {
        return new class extends MerchantModule
        {
            public function columns(): array
            {
                return array_merge(parent::columns(), [
                    ['key' => 'nik', 'label' => 'NIK', 'order' => 5, 'format' => null, 'source' => null],
                ]);
            }
        };
    }

    public function test_export_masks_sensitive_columns_in_csv(): void
    {
        // Merchant::create() (not a raw DB::table insert) so nik is written
        // through SensitiveCast, matching how a real row reaches this table
        // after the 2026-12-25 security review.
        Merchant::create([
            'mid' => 'M001',
            'name' => 'Toko Sensitif',
            'status' => 'active',
            'nik' => '3171000000000001',
        ]);

        $stream = fopen('php://temp', 'w+');
        (new ExportService())->streamCsv($this->moduleWithNikColumn(), $stream);
        rewind($stream);
        $csv = stream_get_contents($stream);

        $this->assertStringNotContainsString('3171000000000001', $csv);
        $this->assertStringContainsString('********', $csv);
    }

    public function test_export_throws_when_action_disabled(): void
    {
        $module = new class extends MerchantModule
        {
            public function actions(): array
            {
                return ['create' => true, 'update' => true, 'delete' => true, 'export' => false, 'import' => true];
            }
        };

        $stream = fopen('php://temp', 'w+');

        $this->expectException(ActionNotEnabledException::class);

        try {
            (new ExportService())->streamCsv($module, $stream);
        } finally {
            rewind($stream);
            $this->assertSame('', stream_get_contents($stream));
        }
    }

    public function test_export_writes_audit_log_entry(): void
    {
        DB::table('merchants')->insert([
            'mid' => 'M002',
            'name' => 'Toko',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $stream = fopen('php://temp', 'w+');
        (new ExportService())->streamCsv(new MerchantModule(), $stream);

        $this->assertDatabaseHas('audit_logs', ['action' => 'exported', 'entity_type' => 'merchant']);
    }

    /**
     * Seed 1200 baris, chunk size 500 (3 chunk, batas chunk di baris
     * ke-500/1000) — membuktikan tidak ada baris yang hilang ATAU
     * terduplikasi tepat di batas antar chunk, bukan cuma total count benar
     * secara kebetulan.
     */
    public function test_export_includes_rows_across_multiple_chunks(): void
    {
        $rows = [];
        for ($i = 1; $i <= 1200; $i++) {
            $rows[] = [
                'mid' => sprintf('M%04d', $i),
                'name' => "Toko {$i}",
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }

        // Insert per batch kecil — SQLite punya batas jumlah parameter per
        // query tunggal, 1200 baris x kolom sekaligus bisa melewatinya.
        foreach (array_chunk($rows, 200) as $batch) {
            DB::table('merchants')->insert($batch);
        }

        $stream = fopen('php://temp', 'w+');
        (new ExportService())->streamCsv(new MerchantModule(), $stream);
        rewind($stream);

        fgetcsv($stream); // header, dilewati

        $mids = [];
        while (($line = fgetcsv($stream)) !== false) {
            $mids[] = $line[0];
        }

        $this->assertCount(1200, $mids);
        $this->assertCount(1200, array_unique($mids));
    }
}
