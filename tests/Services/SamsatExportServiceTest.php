<?php

namespace CoreBank\Master\Tests\Services;

use CoreBank\Master\Services\SamsatExportService;
use CoreBank\Master\Tests\TestCase;

class SamsatExportServiceTest extends TestCase
{
    public function test_csv_for_pivot_writes_header_rows_and_total(): void
    {
        $result = [
            'columns' => [['key' => 'provinsi', 'label' => 'Bapenda Provinsi'], ['key' => 'polda', 'label' => 'Polda']],
            'rows' => [
                ['key' => '1', 'label' => 'Kota A', 'values' => ['provinsi' => 100000.0, 'polda' => 5000.0]],
                ['key' => '2', 'label' => 'Kota B', 'values' => ['provinsi' => 50000.0, 'polda' => 2500.0]],
            ],
            'total' => ['provinsi' => 150000.0, 'polda' => 7500.0],
        ];

        $stream = fopen('php://temp', 'w+');
        $rowCount = (new SamsatExportService())->csvForPivot($result, 'Kab/Kota', $stream);
        rewind($stream);
        $csv = stream_get_contents($stream);

        $this->assertSame(2, $rowCount);
        $this->assertStringContainsString('Kab/Kota,"Bapenda Provinsi",Polda', $csv);
        $this->assertStringContainsString('"Kota A",100000,5000', $csv);
        $this->assertStringContainsString('TOTAL,150000,7500', $csv);
    }

    public function test_csv_for_rincian_pelimpahan_writes_rows_and_balance_status(): void
    {
        $result = [
            'rows' => [
                ['no_rekening' => '1234567890', 'keterangan' => 'IA Dana Talangan EDC E-Samsat', 'dana_tertampung' => 100000.0, 'nominal_pelimpahan' => null],
                ['no_rekening' => '1111111111', 'keterangan' => 'Penerimaan Pembayaran PKB dari Kota A', 'dana_tertampung' => null, 'nominal_pelimpahan' => 100000.0],
            ],
            'total_dana_tertampung' => 100000.0,
            'total_nominal_pelimpahan' => 100000.0,
            'status' => 'seimbang',
        ];

        $stream = fopen('php://temp', 'w+');
        $rowCount = (new SamsatExportService())->csvForRincianPelimpahan($result, $stream);
        rewind($stream);
        $csv = stream_get_contents($stream);

        $this->assertSame(2, $rowCount);
        $this->assertStringContainsString('"No. Rekening",Keterangan,"Dana Tertampung","Nominal Pelimpahan"', $csv);
        $this->assertStringContainsString('IA Dana Talangan EDC E-Samsat', $csv);
        $this->assertStringContainsString('Status,SEIMBANG', $csv);
    }

    public function test_csv_for_summary_flattens_boxes_into_rows_with_group_totals(): void
    {
        $result = [
            'boxes' => [
                'provinsi' => [
                    'key' => 'provinsi', 'label' => 'Bapenda Provinsi', 'nominal' => 104000.0, 'unit' => 1,
                    'items' => [['label' => 'PKB - R2', 'nominal' => 104000.0, 'unit' => 1]],
                ],
            ],
        ];

        $stream = fopen('php://temp', 'w+');
        $rowCount = (new SamsatExportService())->csvForSummary($result, $stream);
        rewind($stream);
        $csv = stream_get_contents($stream);

        $this->assertSame(1, $rowCount);
        $this->assertStringContainsString('"Bapenda Provinsi",R2,1,104000', $csv);
        $this->assertStringContainsString('"Bapenda Provinsi - TOTAL",,1,104000', $csv);
    }
}
