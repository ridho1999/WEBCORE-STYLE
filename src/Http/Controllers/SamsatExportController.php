<?php

namespace CoreBank\Master\Http\Controllers;

use CoreBank\Master\Services\SamsatExportService;
use CoreBank\Master\Services\SamsatFundRemittanceService;
use CoreBank\Master\Services\SamsatSlipDepositService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Jalur export CSV untuk dashboard Samsat (lihat doc-comment
 * SamsatFundRemittanceDashboard/SamsatSlipDepositDashboard untuk alasan
 * dashboard ini bukan ModuleContract). Route-level middleware
 * (feature.flag + module.permission, module key yang sama dengan
 * dashboard-nya) adalah gerbang akses menu; scoping data yang sebenarnya
 * tetap ditegakkan sendiri oleh SamsatFundRemittanceService::receiverScope()
 * di dalam tiap pemanggilan service -- controller ini TIDAK mengulang
 * pengecekan itu, supaya tidak ada dua sumber kebenaran untuk aturan yang
 * sama (sama seperti alasan di SamsatSlipDepositDashboard).
 *
 * $request di sini dipetakan ke stdClass sebelum dioper ke service, bukan
 * dioper langsung sebagai Illuminate\Http\Request: service-service Samsat
 * (diporting dari source lama) meng-clone $request lalu menimpa properti
 * (mis. getRincianPelimpahanData()), dan PHP 8.2+ menandai penimpaan
 * properti dinamis di objek tanpa __set sebagai deprecated -- stdClass
 * tidak kena masalah itu sama sekali.
 */
class SamsatExportController
{
    private function pseudoRequest(Request $request, array $keys): object
    {
        $data = [];
        foreach ($keys as $key) {
            $data[$key] = $request->query($key, '');
        }

        return (object) $data;
    }

    public function fundRemittance(Request $httpRequest, string $jenis): StreamedResponse
    {
        $service = app(SamsatFundRemittanceService::class);
        $pseudoRequest = $this->pseudoRequest($httpRequest, [
            'startDate', 'endDate', 'instansi', 'upt_samsat', 'kota', 'mid', 'asal', 'penerima',
        ]);

        $result = match ($jenis) {
            'summary' => $service->getSummaryData($pseudoRequest),
            'distribusi-provinsi' => $service->getDistribusiProvinsiData($pseudoRequest),
            'distribusi-opsen' => $service->getDistribusiOpsenData($pseudoRequest),
            'rincian-pelimpahan' => $service->getRincianPelimpahanData($pseudoRequest),
            default => abort(404),
        };

        $export = app(SamsatExportService::class);

        return response()->streamDownload(function () use ($export, $jenis, $result) {
            $output = fopen('php://output', 'w');

            match ($jenis) {
                'summary' => $export->csvForSummary($result, $output),
                'rincian-pelimpahan' => $export->csvForRincianPelimpahan($result, $output),
                'distribusi-provinsi' => $export->csvForPivot($result, 'Kab/Kota Asal', $output),
                'distribusi-opsen' => $export->csvForPivot($result, 'Kab/Kota Asal', $output),
            };

            fclose($output);
        }, "samsat-{$jenis}.csv", ['Content-Type' => 'text/csv']);
    }

    public function slipDeposit(Request $httpRequest, string $jenis): StreamedResponse
    {
        $service = app(SamsatSlipDepositService::class);
        $pseudoRequest = $this->pseudoRequest($httpRequest, [
            'startDate', 'endDate', 'recipient', 'kabupaten',
        ]);

        $page = $service->getPageData($pseudoRequest);

        if ($page['rc'] !== 0) {
            abort(403, $page['rm'] ?? 'Akun ini tidak terhubung ke instansi penerima manapun.');
        }

        $result = match ($jenis) {
            'kategori' => $page['kategori'],
            'asal' => $page['asal'],
            default => abort(404),
        };

        $export = app(SamsatExportService::class);
        $axisLabel = $jenis === 'asal' ? 'Asal' : 'Kategori Kendaraan';

        return response()->streamDownload(function () use ($export, $result, $axisLabel) {
            $output = fopen('php://output', 'w');
            $export->csvForPivot($result, $axisLabel, $output);
            fclose($output);
        }, "samsat-slip-deposit-{$jenis}.csv", ['Content-Type' => 'text/csv']);
    }
}
