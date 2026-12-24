<?php

namespace CoreBank\Master\Services;

/**
 * Ekspor CSV untuk output pivot/ringkasan SamsatFundRemittanceService &
 * SamsatSlipDepositService.
 *
 * TIDAK memakai ExportService yang sudah ada: ExportService di-chunk
 * (chunkById(500, ...)) khusus untuk tabel transaksi mentah yang tumbuh
 * 800rb-1 juta baris/hari (lihat komentarnya sendiri) dan mengharuskan
 * ModuleContract::baseQuery()/actions()['export']. Output di sini BUKAN
 * baris mentah -- sudah berupa agregat per kab/kota/kategori/instansi
 * (puluhan-ratusan baris, dibatasi oleh jumlah kab/kota x jumlah grup
 * instansi, bukan oleh jumlah transaksi), dan dihitung di PHP (array),
 * bukan satu query Eloquent yang bisa di-chunk. Memaksakan bentuk itu ke
 * sini cuma menambah lapisan tak perlu untuk data yang memang sudah kecil
 * & sudah terbungkus. Scoping akses sudah ditegakkan SEBELUM array hasil
 * ini ada (lewat SamsatFundRemittanceService::applyAccessScope()), jadi
 * tidak ada flag actions()['export'] terpisah di sini -- siapa pun yang
 * berhak melihat dashboard ini berhak mengekspornya.
 */
class SamsatExportService
{
    /**
     * Untuk output berbentuk {columns, rows, total} (getDistribusiProvinsiData,
     * getDistribusiOpsenData, getKategoriBreakdown, getAsalBreakdown) --
     * satu baris per entri rows, kolom pertama adalah label axis (mis.
     * nama kab/kota), diikuti satu kolom per entri columns, ditutup baris
     * TOTAL.
     */
    public function csvForPivot(array $result, string $axisLabel, $output): int
    {
        $columnKeys = array_column($result['columns'], 'key');
        $columnLabels = array_column($result['columns'], 'label');

        fputcsv($output, array_merge([$axisLabel], $columnLabels));

        $rowCount = 0;
        foreach ($result['rows'] as $row) {
            fputcsv($output, array_merge(
                [$row['label']],
                array_map(fn ($key) => $row['values'][$key] ?? 0, $columnKeys)
            ));
            $rowCount++;
        }

        if (! empty($result['total'])) {
            fputcsv($output, array_merge(
                ['TOTAL'],
                array_map(fn ($key) => $result['total'][$key] ?? 0, $columnKeys)
            ));
        }

        $this->recordExport('samsat_pivot', $rowCount);

        return $rowCount;
    }

    /**
     * Untuk getRincianPelimpahanData() -- sudah flat, ditutup baris status
     * keseimbangan (bukan baris data, jadi dipisah dari $rowCount yang
     * diaudit).
     */
    public function csvForRincianPelimpahan(array $result, $output): int
    {
        fputcsv($output, ['No. Rekening', 'Keterangan', 'Dana Tertampung', 'Nominal Pelimpahan']);

        $rowCount = 0;
        foreach ($result['rows'] as $row) {
            fputcsv($output, [$row['no_rekening'], $row['keterangan'], $row['dana_tertampung'], $row['nominal_pelimpahan']]);
            $rowCount++;
        }

        fputcsv($output, []);
        fputcsv($output, ['Total Dana Tertampung', $result['total_dana_tertampung']]);
        fputcsv($output, ['Total Nominal Pelimpahan', $result['total_nominal_pelimpahan']]);
        fputcsv($output, ['Status', strtoupper($result['status'])]);

        $this->recordExport('samsat_rincian_pelimpahan', $rowCount);

        return $rowCount;
    }

    /**
     * Untuk getSummaryData() -- meratakan boxes->items jadi satu baris per
     * (instansi, kategori kendaraan).
     */
    public function csvForSummary(array $result, $output): int
    {
        fputcsv($output, ['Instansi', 'Kategori Kendaraan', 'Unit', 'Nominal']);

        $rowCount = 0;
        foreach ($result['boxes'] as $box) {
            foreach ($box['items'] as $item) {
                [$prefix, $kategori] = array_pad(explode(' - ', $item['label'], 2), 2, '');
                fputcsv($output, [$box['label'], $kategori !== '' ? $kategori : $item['label'], $item['unit'], $item['nominal']]);
                $rowCount++;
            }
            fputcsv($output, [$box['label'].' - TOTAL', '', $box['unit'], $box['nominal']]);
        }

        $this->recordExport('samsat_summary', $rowCount);

        return $rowCount;
    }

    private function recordExport(string $label, int $rowCount): void
    {
        app(AuditService::class)->record(
            'exported',
            $label,
            0,
            ['row_count' => $rowCount],
            [],
            auth()->id() !== null ? (string) auth()->id() : null,
        );
    }
}
