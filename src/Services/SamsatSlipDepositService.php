<?php

namespace CoreBank\Master\Services;

use CoreBank\Master\Modules\Base\Models\InstansiReceiver;
use Illuminate\Support\Facades\DB;

/**
 * Padanan SamsatSlipDepositService di project lama -- tampilan "slip
 * setoran" per instansi: satu kartu ringkasan + dua tabel (per kategori
 * kendaraan, per kab/kota asal), dipakai baik oleh admin akses penuh
 * (bisa pilih instansi/kab-kota mana yang dilihat) maupun akun yang sudah
 * ter-scope ke satu instansi penerima.
 *
 * Reuse SamsatFundRemittanceService untuk instansiMap/kotaAxis/scoping
 * (persis seperti source lama, yang juga `new SamsatFundRemittanceService`
 * di dalam kelas ini) -- lihat SamsatFundRemittanceService untuk alasan
 * setiap penyesuaian skema (kota_id FK terpadu, group/kota_id eksplisit
 * dsb). resolveReceiverScope()'s id-convention + pencocokan nama milik
 * source lama TIDAK diporting di sini juga, karena
 * SamsatFundRemittanceService::receiverScope() sudah jadi satu-satunya
 * sumber scope yang dipakai bersama oleh dua fitur Samsat ini.
 */
class SamsatSlipDepositService
{
    private SamsatFundRemittanceService $fund;

    public function __construct(?SamsatFundRemittanceService $fund = null)
    {
        $this->fund = $fund ?? new SamsatFundRemittanceService();
    }

    /**
     * Resolves instansi (dan kab/kota untuk kabkota) yang request ini boleh
     * lihat. Akun ter-scope (instance_receiver_id terisi) SELALU memakai
     * scope-nya sendiri -- request->recipient/kabupaten hanya berlaku untuk
     * akun akses penuh (instance_receiver_id kosong), supaya akun ter-scope
     * tidak bisa memperluas pandangannya sendiri lewat parameter request.
     */
    public function resolveContext($request = null): ?array
    {
        $instansiMap = $this->fund->getInstansiMap();
        $scope = $this->fund->receiverScope();
        $fullAccess = $scope['group'] === null;

        $kotaAxis = $this->fund->getKotaAxis();

        if ($fullAccess) {
            $group = $request ? ($request->recipient ?: '') : '';
            if (! isset($instansiMap[$group])) {
                $group = 'provinsi';
            }

            $kotaId = null;
            if ($group === 'kabkota' && $request) {
                $requested = (string) ($request->kabupaten ?: 'all');
                $kotaId = ($requested !== 'all' && $requested !== '') ? (int) $requested : null;
            }

            $instansiLabel = $instansiMap[$group]['label'];
        } else {
            $group = $scope['group'];
            $kotaId = $scope['kota_id'];

            // Grup kabkota tanpa kota_id bukan scope yang bisa dipakai --
            // daripada jatuh ke "lihat semua kab/kota" tanpa sengaja, akun
            // ini dianggap tidak terhubung ke instansi manapun yang valid.
            if ($group === 'kabkota' && $kotaId === null) {
                return null;
            }

            // Label dari baris instansi_receivers itu sendiri (nama yang
            // bank admin isi), bukan dari sumbu kota -- sumbu kota hanya
            // berisi kab/kota yang punya UPT Samsat aktif, sementara
            // receiver bisa terdaftar untuk kab/kota mana pun.
            $instansiLabel = $group === 'kabkota'
                ? (InstansiReceiver::find(auth()->user()->instance_receiver_id)?->instansi_receiver_name ?? ($kotaAxis[$kotaId] ?? (string) $kotaId))
                : $instansiMap[$group]['label'];
        }

        return [
            'full_access' => $fullAccess,
            'group' => $group,
            'group_label' => $instansiMap[$group]['label'],
            'instansi_label' => $instansiLabel,
            'kota_id' => $kotaId,
            'kota_label' => $kotaId !== null ? ($kotaAxis[$kotaId] ?? (string) $kotaId) : null,
            'tabs' => $fullAccess ? array_map(fn ($item) => $item['label'], $instansiMap) : [],
            'kota_options' => $fullAccess ? $kotaAxis : [],
        ];
    }

    private function periodRange($request): array
    {
        return [$request->startDate, $request->endDate];
    }

    private function componentExpr(array $items): string
    {
        $terms = [];
        foreach ($items as $item) {
            $sign = ($item['sign'] ?? 1) < 0 ? '-' : '+';
            $terms[] = "{$sign} COALESCE({$item['col']},0)";
        }

        return ltrim(implode(' ', $terms), '+ ');
    }

    /**
     * Tabel 1: satu baris per kategori kendaraan, satu kolom per item
     * BERTANDA POSITIF dalam formula grup ini (diskon ikut menambah/
     * mengurangi row_total tapi tidak dapat kolom sendiri), plus kolom
     * TOTAL.
     */
    public function getKategoriBreakdown($request, array $context): array
    {
        $instansiMap = $this->fund->getInstansiMap();
        if (empty($instansiMap[$context['group']]['items'])) {
            return ['columns' => [], 'rows' => [], 'total' => [], 'total_unit' => 0, 'total_nominal' => 0];
        }

        $allItems = $instansiMap[$context['group']]['items'];
        $visibleItems = array_filter($allItems, fn ($item) => ($item['sign'] ?? 1) >= 0);

        [$startDate, $endDate] = $this->periodRange($request);

        $jenisExpr = "COALESCE(sttd.jenis_kendaraan_alias, 'LAINNYA')";
        $selects = ["{$jenisExpr} as jenis_kendaraan", 'COUNT(*) as unit_count'];
        foreach ($allItems as $i => $item) {
            $sign = ($item['sign'] ?? 1) < 0 ? '-' : '+';
            $selects[] = "COALESCE(SUM({$sign} COALESCE({$item['col']},0)),0) as item_{$i}";
        }

        $kotaId = $context['kota_id'];

        $query = DB::table('tax_transaction')
            ->leftJoin('merchants as merchant', 'tax_transaction.mid', '=', 'merchant.mid')
            ->leftJoin('samsat_tax_transaction_detail as sttd', 'sttd.transaction_id', '=', 'tax_transaction.transaction_id')
            ->where('tax_transaction.transaction_time', '>=', $startDate)
            ->where('tax_transaction.transaction_time', '<', $endDate)
            ->when($kotaId !== null, fn ($q) => $q->where('sttd.opsen_kota_id', $kotaId))
            ->groupBy(DB::raw($jenisExpr))
            ->orderBy('jenis_kendaraan')
            ->selectRaw(implode(', ', $selects));

        $queryRows = $this->fund->applyAccessScope(SamsatFundRemittanceService::applyPelimpahanScope($query))->get();

        $columns = [];
        foreach ($visibleItems as $i => $item) {
            $columns[] = ['key' => 'item_'.$i, 'label' => $item['label']];
        }
        $columns[] = ['key' => 'row_total', 'label' => 'TOTAL'];

        $total = array_fill_keys(array_column($columns, 'key'), 0);
        $totalUnit = 0;

        $rows = [];
        foreach ($queryRows as $row) {
            $values = [];
            $rowTotal = 0;
            foreach ($allItems as $i => $item) {
                $nominal = (float) $row->{'item_'.$i};
                $rowTotal += $nominal;

                if (isset($visibleItems[$i])) {
                    $values['item_'.$i] = $nominal;
                    $total['item_'.$i] += $nominal;
                }
            }
            $values['row_total'] = $rowTotal;
            $total['row_total'] += $rowTotal;
            $totalUnit += (int) $row->unit_count;

            $rows[] = ['key' => $row->jenis_kendaraan, 'label' => $row->jenis_kendaraan, 'unit' => (int) $row->unit_count, 'values' => $values];
        }

        return ['columns' => $columns, 'rows' => $rows, 'total' => $total, 'total_unit' => $totalUnit, 'total_nominal' => $total['row_total']];
    }

    /**
     * Tabel 2: kab/kota di kolom, plus kolom TOTAL. Bapenda Kab/Kota dapat
     * matriks asal x tujuan penuh (diagonal = "dibayar di domisili
     * sendiri"); 3 instansi lain tujuannya tunggal, jadi dapat satu baris
     * tersebar di kolom asal.
     */
    public function getAsalBreakdown($request, array $context): array
    {
        $instansiMap = $this->fund->getInstansiMap();
        if (empty($instansiMap[$context['group']]['items'])) {
            return ['columns' => [], 'rows' => [], 'total' => [], 'is_matrix' => false];
        }

        [$startDate, $endDate] = $this->periodRange($request);
        $expr = $this->componentExpr($instansiMap[$context['group']]['items']);
        $axis = $this->fund->getKotaAxis();

        return $context['group'] === 'kabkota'
            ? $this->asalMatrix($context, $expr, $axis, $startDate, $endDate)
            : $this->asalSingleRow($context, $expr, $axis, $startDate, $endDate);
    }

    private function asalBaseQuery(string $expr, array $context, string $startDate, string $endDate, array $extraSelect, array $groupBy): \Illuminate\Support\Collection
    {
        $kotaId = $context['kota_id'];

        $query = DB::table('tax_transaction')
            ->leftJoin('merchants as merchant', 'tax_transaction.mid', '=', 'merchant.mid')
            ->leftJoin('samsat_tax_transaction_detail as sttd', 'sttd.transaction_id', '=', 'tax_transaction.transaction_id')
            ->where('tax_transaction.transaction_time', '>=', $startDate)
            ->where('tax_transaction.transaction_time', '<', $endDate)
            ->when($kotaId !== null, fn ($q) => $q->where('sttd.opsen_kota_id', $kotaId))
            ->groupBy($groupBy)
            ->selectRaw(implode(', ', array_merge($extraSelect, ["COALESCE(SUM({$expr}),0) as nominal"])));

        return $this->fund->applyAccessScope(SamsatFundRemittanceService::applyPelimpahanScope($query))->get();
    }

    /** Null bila kode tidak ada di sumbu kab/kota terdaftar. */
    private function placeOnAxis($kotaId, array $axis): ?int
    {
        $kotaId = $kotaId === null ? null : (int) $kotaId;

        return ($kotaId !== null && isset($axis[$kotaId])) ? $kotaId : null;
    }

    private function asalSingleRow(array $context, string $expr, array $axis, string $startDate, string $endDate): array
    {
        $queryRows = $this->asalBaseQuery($expr, $context, $startDate, $endDate, ['sttd.loket_kota_id as loket_kota_id'], ['sttd.loket_kota_id']);

        $observed = [];
        foreach ($queryRows as $row) {
            $kotaId = $this->placeOnAxis($row->loket_kota_id, $axis);
            if ($kotaId === null) {
                continue;
            }
            $observed[$kotaId] = ($observed[$kotaId] ?? 0) + (float) $row->nominal;
        }

        [$columns, $total] = $this->axisColumns($axis);

        $values = [];
        $rowTotal = 0;
        foreach ($axis as $kotaId => $label) {
            $nominal = $observed[$kotaId] ?? 0;
            $values[(string) $kotaId] = $nominal;
            $total[(string) $kotaId] += $nominal;
            $rowTotal += $nominal;
        }
        $values['row_total'] = $rowTotal;
        $total['row_total'] = $rowTotal;

        return [
            'columns' => $columns,
            'rows' => [['key' => $context['group'], 'label' => $context['instansi_label'], 'values' => $values]],
            'total' => $total,
            'is_matrix' => false,
        ];
    }

    private function asalMatrix(array $context, string $expr, array $axis, string $startDate, string $endDate): array
    {
        $queryRows = $this->asalBaseQuery(
            $expr, $context, $startDate, $endDate,
            ['sttd.loket_kota_id as loket_kota_id', 'sttd.opsen_kota_id as opsen_kota_id'],
            ['sttd.loket_kota_id', 'sttd.opsen_kota_id']
        );

        $observed = [];
        foreach ($queryRows as $row) {
            $asal = $this->placeOnAxis($row->loket_kota_id, $axis);
            $tujuan = $this->placeOnAxis($row->opsen_kota_id, $axis);
            if ($asal === null || $tujuan === null) {
                continue;
            }
            $observed[$asal][$tujuan] = ($observed[$asal][$tujuan] ?? 0) + (float) $row->nominal;
        }

        // Akun ter-scope hanya punya satu tujuan sendiri -- matriks menyempit
        // ke kolom itu saja, bentuknya tetap sama, scope tetap ditegakkan di SQL.
        $kotaId = $context['kota_id'];
        $tujuanAxis = $kotaId !== null ? [$kotaId => ($axis[$kotaId] ?? (string) $kotaId)] : $axis;

        [$columns, $total] = $this->axisColumns($tujuanAxis);

        $rows = [];
        foreach ($axis as $asalId => $asalLabel) {
            $values = [];
            $rowTotal = 0;
            foreach ($tujuanAxis as $tujuanId => $tujuanLabel) {
                $nominal = $observed[$asalId][$tujuanId] ?? 0;
                $values[(string) $tujuanId] = $nominal;
                $total[(string) $tujuanId] += $nominal;
                $rowTotal += $nominal;
            }
            $values['row_total'] = $rowTotal;
            $total['row_total'] += $rowTotal;

            $rows[] = ['key' => (string) $asalId, 'label' => $asalLabel, 'values' => $values];
        }

        return ['columns' => $columns, 'rows' => $rows, 'total' => $total, 'is_matrix' => true];
    }

    /** @return array{0: array, 1: array} [columns, total yang di-nol-kan] */
    private function axisColumns(array $axis): array
    {
        $columns = [];
        $total = [];
        foreach ($axis as $kotaId => $label) {
            $columns[] = ['key' => (string) $kotaId, 'label' => $label];
            $total[(string) $kotaId] = 0;
        }
        $columns[] = ['key' => 'row_total', 'label' => 'TOTAL'];
        $total['row_total'] = 0;

        return [$columns, $total];
    }

    /**
     * Semua yang dibutuhkan halaman dalam satu panggilan, supaya kartu
     * ringkasan dan dua tabelnya selalu konsisten satu sama lain.
     */
    public function getPageData($request): array
    {
        $context = $this->resolveContext($request);
        if ($context === null) {
            return ['rc' => 403, 'rm' => 'Akun ini tidak terhubung ke instansi penerima manapun.'];
        }

        $kategori = $this->getKategoriBreakdown($request, $context);
        $asal = $this->getAsalBreakdown($request, $context);

        return [
            'rc' => 0,
            'context' => [
                'full_access' => $context['full_access'],
                'group' => $context['group'],
                'group_label' => $context['group_label'],
                'instansi_label' => $context['instansi_label'],
                'kota_id' => $context['kota_id'],
                'kota_label' => $context['kota_label'],
            ],
            'summary' => ['nominal' => $kategori['total_nominal'], 'unit' => $kategori['total_unit']],
            'kategori' => $kategori,
            'asal' => $asal,
        ];
    }
}
