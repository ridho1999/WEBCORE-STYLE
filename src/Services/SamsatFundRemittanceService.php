<?php

namespace CoreBank\Master\Services;

use CoreBank\Master\Modules\Base\Models\InstansiReceiver;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Padanan SamsatFundRemittanceService di project lama -- dashboard
 * distribusi dana pajak kendaraan (PKB, BBNKB, SWDKLLJ, Opsen, Admin
 * STNK/TNKB) ke 4 jenis instansi penerima: Bapenda Provinsi, Bapenda per
 * Kab/Kota (Opsen), PT Jasa Raharja, Polda.
 *
 * Perbedaan desain dari source lama (lihat tests/TestCase.php untuk alasan
 * lengkap setiap retrofit skema):
 *
 * - Scoping akses: source lama pakai auth('admin')->user()->role (kode
 *   angka 1=penuh/100=ter-scope) + reff_instansi_receiver.instansi_receiver_id
 *   (3 id singleton hardcode 15/16/17) + pencocokan NAMA (normalizeKotaName())
 *   untuk resolve grup kabkota. Proyek ini tidak punya kode role numerik --
 *   scoping di sini murni dari instansi_receivers.group/kota_id (kolom
 *   eksplisit, retrofit reff_instansi_receiver) yang dirujuk langsung dari
 *   users.instance_receiver_id. Tidak ada lagi id singleton ataupun
 *   pencocokan nama -- fungsi normalizeKotaName() TIDAK diporting, jadi
 *   tidak perlu.
 * - Sumbu kab/kota: source lama punya DUA sumbu paralel (getKotaAxis() by
 *   city_code untuk matriks Opsen, getUptKotaAxis() by city_id untuk
 *   distribusi Provinsi) karena city_code (kode BPS mentah) dan city_id
 *   (PK internal) adalah DUA ruang id berbeda di source lama. Di sini kedua
 *   sumbu itu disatukan jadi SATU getKotaAxis() yang mengembalikan
 *   [reff_kota.id => name_kota], karena reff_upt_samsat.kota_id,
 *   sttd.loket_kota_id dan sttd.opsen_kota_id semuanya sudah FK langsung ke
 *   reff_kota.id (tidak ada lagi kode BPS mentah untuk dicocokkan).
 * - AdminScope::apply()/isMerchantAdmin(): mekanisme cross-cutting generik
 *   milik source lama yang scope-nya tidak diketahui dari sini (bukan hal
 *   spesifik Samsat) -- TIDAK diporting, konsisten dengan keputusan yang
 *   sama untuk mekanisme lintas-tenant lain di proyek ini. Tidak ada konsep
 *   "akun merchant" di proyek ini (modul di proyek ini semuanya untuk staff
 *   bank), jadi scoping per-merchant juga tidak relevan.
 * - sttd.upt (whereNotNull filter di source lama, menandai baris sttd yang
 *   sudah "dipetakan"): tidak diporting sebagai kolom terpisah -- efeknya
 *   (baris yang belum terpetakan tidak masuk matriks) sudah otomatis
 *   didapat dari null-exclusion FK (loket_kota_id/opsen_kota_id kosong =
 *   tidak match sumbu kota), jadi kolom terpisah untuk itu jadi mubazir.
 */
class SamsatFundRemittanceService
{
    protected array $instansiMap = [
        'provinsi' => [
            'label' => 'Bapenda Provinsi',
            'prefix' => 'PKB',
            'items' => [
                ['label' => 'POKOK PKB', 'col' => 'tax_transaction.samsat_pokok_pkb'],
                ['label' => 'DENDA PKB', 'col' => 'tax_transaction.samsat_denda_pkb'],
                ['label' => 'POKOK BBNKB', 'col' => 'COALESCE(sttd.pokok_bbnkb, tax_transaction.samsat_bbpnkb)'],
                ['label' => 'DENDA BBNKB', 'col' => 'sttd.denda_bbnkb'],
                ['label' => 'TUNGGAKAN POKOK PKB', 'col' => 'COALESCE(sttd.tunggakan_pokok_pkb, tax_transaction.samsat_tunggakan_pkb)'],
                ['label' => 'TUNGGAKAN DENDA PKB', 'col' => 'tax_transaction.samsat_tunggakan_denda_pkb'],
                ['label' => 'TUNGGAKAN POKOK BBNKB', 'col' => 'sttd.tunggakan_pokok_bbnkb'],
                ['label' => 'TUNGGAKAN DENDA BBNKB', 'col' => 'sttd.tunggakan_denda_bbnkb'],
                ['label' => 'POKOK SP3', 'col' => 'tax_transaction.samsat_pokok_sp3'],
                ['label' => 'DENDA SP3', 'col' => 'sttd.denda_sp3'],
                ['label' => 'POKOK NILAI SP3', 'col' => 'sttd.pokok_nilai_sp3'],
                ['label' => 'TUNGGAKAN POKOK SP3', 'col' => 'sttd.tunggakan_pokok_sp3'],
                ['label' => 'TUNGGAKAN DENDA SP3', 'col' => 'sttd.tunggakan_denda_sp3'],
                ['label' => 'PRORATA', 'col' => 'sttd.prorata'],
                ['label' => 'DISKON POKOK PKB', 'col' => 'sttd.discount_pokok_pkb', 'sign' => -1],
                ['label' => 'DISKON DENDA PKB', 'col' => 'sttd.discount_denda_pkb', 'sign' => -1],
                ['label' => 'DISKON TUNGGAKAN POKOK PKB', 'col' => 'sttd.discount_tunggakan_pokok_pkb', 'sign' => -1],
                ['label' => 'DISKON TUNGGAKAN DENDA PKB', 'col' => 'sttd.discount_tunggakan_denda_pkb', 'sign' => -1],
                ['label' => 'DISKON POKOK BBNKB', 'col' => 'sttd.discount_pokok_bbnkb', 'sign' => -1],
                ['label' => 'DISKON DENDA BBNKB', 'col' => 'sttd.discount_denda_bbnkb', 'sign' => -1],
            ],
        ],
        'kabkota' => [
            'label' => 'Bapenda Kota/Kabupaten',
            'prefix' => 'Opsen',
            'items' => [
                ['label' => 'OPSEN POKOK PKB', 'col' => 'tax_transaction.samsat_opsen_pokok_pkb'],
                ['label' => 'OPSEN DENDA PKB', 'col' => 'tax_transaction.samsat_denda_opsen_pkb'],
                ['label' => 'OPSEN POKOK BBNKB', 'col' => 'sttd.opsen_pokok_bbnkb'],
                ['label' => 'OPSEN DENDA BBNKB', 'col' => 'sttd.opsen_denda_bbnkb'],
                ['label' => 'OPSEN TUNGGAKAN POKOK PKB', 'col' => 'tax_transaction.samsat_tunggakan_opsen_pkb'],
                ['label' => 'OPSEN TUNGGAKAN DENDA PKB', 'col' => 'tax_transaction.samsat_denda_tunggakan_opsen_pkb'],
                ['label' => 'OPSEN TUNGGAKAN POKOK BBNKB', 'col' => 'sttd.opsen_tunggakan_pokok_bbnkb'],
                ['label' => 'OPSEN TUNGGAKAN DENDA BBNKB', 'col' => 'sttd.opsen_tunggakan_denda_bbnkb'],
            ],
        ],
        'jasaraharja' => [
            'label' => 'PT Jasa Raharja',
            'prefix' => 'SWDKLLJ',
            'items' => [
                ['label' => 'POKOK SWDKLLJ', 'col' => 'tax_transaction.samsat_pokok_swdkljj'],
                ['label' => 'DENDA SWDKLLJ', 'col' => 'tax_transaction.samsat_denda_swdkljj'],
                ['label' => 'TUNGGAKAN POKOK SWDKLLJ', 'col' => 'tax_transaction.samsat_tunggakan_swdkljj'],
                ['label' => 'TUNGGAKAN DENDA SWDKLLJ', 'col' => 'tax_transaction.samsat_tunggakan_denda_swdkljj'],
                ['label' => 'DISKON POKOK SWDKLLJ', 'col' => 'sttd.discount_pokok_swdkllj', 'sign' => -1],
                ['label' => 'DISKON DENDA SWDKLLJ', 'col' => 'sttd.discount_denda_swdkllj', 'sign' => -1],
                ['label' => 'DISKON TUNGGAKAN POKOK SWDKLLJ', 'col' => 'sttd.discount_tunggakan_pokok_swdkllj', 'sign' => -1],
                ['label' => 'DISKON TUNGGAKAN DENDA SWDKLLJ', 'col' => 'sttd.discount_tunggakan_denda_swdkllj', 'sign' => -1],
            ],
        ],
        'polda' => [
            'label' => 'Polda',
            'prefix' => 'Admin STNK',
            'items' => [
                ['label' => 'POKOK ADMIN STNK', 'col' => 'sttd.pokok_admstnk'],
                ['label' => 'DENDA ADMIN STNK', 'col' => 'sttd.denda_admstnk'],
                ['label' => 'POKOK ADMIN TNKB', 'col' => 'sttd.pokok_admtnk'],
                ['label' => 'DENDA ADMIN TNKB', 'col' => 'sttd.denda_admtnk'],
                ['label' => 'TUNGGAKAN POKOK ADMIN STNK', 'col' => 'sttd.tunggakan_pokok_admstnk'],
                ['label' => 'TUNGGAKAN DENDA ADMIN STNK', 'col' => 'sttd.tunggakan_denda_admstnk'],
                ['label' => 'TUNGGAKAN POKOK ADMIN TNKB', 'col' => 'sttd.tunggakan_pokok_admtnk'],
                ['label' => 'TUNGGAKAN DENDA ADMIN TNKB', 'col' => 'sttd.tunggakan_denda_admtnk'],
            ],
        ],
    ];

    /**
     * Kolom "Keterangan" pada Rincian Pelimpahan Dana, per instansi
     * penerima. Hanya Opsen yang punya kab/kota tujuan.
     */
    private static array $keteranganFormat = [
        'provinsi' => 'Penerimaan Pembayaran PKB dari {asal}',
        'jasaraharja' => 'Penerimaan PT Jasa Raharja dari {asal}',
        'polda' => 'Penerimaan Kepolisian dari {asal}',
        'kabkota' => 'Opsen Pembayaran Pajak dari {asal} ke {penerima}',
    ];

    public function getInstansiMap(): array
    {
        return $this->instansiMap;
    }

    public function getInstansiOptions(): array
    {
        return array_map(fn ($group) => $group['label'], $this->instansiMap);
    }

    /**
     * Akun tanpa instance_receiver_id melihat semua instansi (akses penuh).
     * Akun dengan instance_receiver_id selalu ter-scope ke instansi itu --
     * group dan kota_id diambil langsung dari instansi_receivers, bukan
     * disimpulkan dari id singleton atau nama seperti source lama.
     */
    public function receiverScope(): array
    {
        $user = auth()->user();
        if (! $user) {
            // Dana Samsat adalah data finansial -- tanpa sesi login, caller
            // tidak boleh diam-diam dianggap "akses penuh tanpa scope".
            // Middleware route adalah pertahanan pertama; ini pertahanan
            // kedua di titik yang benar-benar menentukan scope data.
            throw new AuthorizationException('Harus login untuk mengakses data rekonsiliasi dana Samsat.');
        }
        if (! $user->instance_receiver_id) {
            return ['group' => null, 'kota_id' => null];
        }

        $receiver = InstansiReceiver::find($user->instance_receiver_id);
        if (! $receiver) {
            throw new AuthorizationException('Instansi penerima belum dipetakan.');
        }

        return ['group' => $receiver->group, 'kota_id' => $receiver->kota_id];
    }

    public function applyAccessScope(Builder $query): Builder
    {
        $scope = $this->receiverScope();
        if ($scope['kota_id'] !== null) {
            $query->where('sttd.opsen_kota_id', $scope['kota_id']);
        }

        return $query;
    }

    /**
     * Membatasi query ke transaksi yang terhitung "pelimpahan": pembayaran
     * yang sudah berhasil diambil (transaction_status_id = 0), terlepas
     * dari status sinkronisasi ke sistem lain.
     */
    public static function applyPelimpahanScope(Builder $query): Builder
    {
        return $query->where('tax_transaction.transaction_status_id', 0);
    }

    /**
     * Sumbu kab/kota: satu entri per kab/kota yang punya UPT Samsat aktif.
     * Dipakai baik untuk distribusi Provinsi (per device.upt_samsat_id)
     * maupun matriks Opsen (per sttd.loket_kota_id/opsen_kota_id) -- lihat
     * catatan desain di atas kelas ini.
     *
     * @return array<int,string> reff_kota.id => name_kota
     */
    public function getKotaAxis(): array
    {
        return DB::table('reff_upt_samsat as u')
            ->join('reff_kota as k', 'k.id', '=', 'u.kota_id')
            ->where('u.is_active', true)
            ->groupBy('u.kota_id', 'k.name_kota')
            ->orderBy('k.name_kota')
            ->pluck('k.name_kota', 'u.kota_id')
            ->all();
    }

    protected function componentExpr(array $items): string
    {
        $terms = [];
        foreach ($items as $item) {
            $sign = ($item['sign'] ?? 1) < 0 ? '-' : '+';
            $terms[] = "{$sign} COALESCE({$item['col']},0)";
        }

        return ltrim(implode(' ', $terms), '+ ');
    }

    protected function baseTransactionQuery(string $startDate, string $endDate): Builder
    {
        return DB::table('tax_transaction')
            ->leftJoin('merchants as merchant', 'tax_transaction.mid', '=', 'merchant.mid')
            ->leftJoin('devices as device', 'tax_transaction.device_id', '=', 'device.id')
            ->leftJoin('samsat_tax_transaction_detail as sttd', 'sttd.transaction_id', '=', 'tax_transaction.transaction_id')
            ->where('tax_transaction.transaction_time', '>=', $startDate)
            ->where('tax_transaction.transaction_time', '<', $endDate);
    }

    /**
     * Ringkasan nominal & unit per instansi penerima, dipecah per kategori
     * kendaraan (sttd.jenis_kendaraan_alias, default 'LAINNYA').
     */
    public function getSummaryData($request): array
    {
        $startDate = $request->startDate;
        $endDate = $request->endDate;
        $instansiFilter = $request->instansi ?: 'all';

        $scope = $this->receiverScope();
        $instansiMap = array_filter($this->instansiMap, function ($group, $key) use ($scope) {
            return ! empty($group['items']) && ($scope['group'] === null || $key === $scope['group']);
        }, ARRAY_FILTER_USE_BOTH);

        if (empty($instansiMap)) {
            return ['boxes' => [], 'groups' => []];
        }

        $jenisExpr = "COALESCE(sttd.jenis_kendaraan_alias, 'LAINNYA')";
        $selects = ["{$jenisExpr} as jenis_kendaraan", 'COUNT(*) as unit_count'];
        foreach ($instansiMap as $key => $group) {
            $expr = $this->componentExpr($group['items']);
            $selects[] = "COALESCE(SUM({$expr}),0) as nominal_{$key}";
        }

        $query = $this->baseTransactionQuery($startDate, $endDate)
            ->when($request->upt_samsat ?? null, fn ($q, $v) => $v !== 'all' ? $q->where('device.upt_samsat_id', $v) : $q)
            ->when($request->kota ?? null, fn ($q, $v) => $v !== 'all' ? $q->where('merchant.kota_id', $v) : $q)
            ->when($request->mid ?? null, fn ($q, $v) => $v !== 'all' ? $q->where('tax_transaction.mid', $v) : $q)
            ->groupBy(DB::raw($jenisExpr))
            ->orderBy('jenis_kendaraan')
            ->selectRaw(implode(', ', $selects));

        $rows = $this->applyAccessScope(self::applyPelimpahanScope($query))->get();

        $groups = [];
        foreach ($instansiMap as $key => $group) {
            $items = [];
            $groupNominal = 0;
            $groupUnit = 0;
            $prefix = $group['prefix'] ?? $group['label'];
            foreach ($rows as $row) {
                $nominal = (float) $row->{'nominal_'.$key};
                $unit = (int) $row->unit_count;
                $groupNominal += $nominal;
                $groupUnit += $unit;

                $items[] = ['label' => $prefix.' - '.$row->jenis_kendaraan, 'nominal' => $nominal, 'unit' => $unit];
            }

            $groups[$key] = [
                'key' => $key, 'label' => $group['label'],
                'nominal' => $groupNominal, 'unit' => $groupUnit, 'items' => $items,
            ];
        }

        $tableGroups = ($instansiFilter !== 'all' && isset($groups[$instansiFilter])) ? [$groups[$instansiFilter]] : array_values($groups);

        return ['boxes' => $groups, 'groups' => $tableGroups];
    }

    /**
     * PKB/BBNKB/SWDKLLJ/Admin (semua grup kecuali kabkota), dipecah per
     * kab/kota asal transaksi (lewat device.upt_samsat_id).
     */
    public function getDistribusiProvinsiData($request): array
    {
        $startDate = $request->startDate;
        $endDate = $request->endDate;

        $scope = $this->receiverScope();
        $instansiMap = array_filter($this->instansiMap, function ($group, $key) use ($scope) {
            return $key !== 'kabkota' && ! empty($group['items']) && ($scope['group'] === null || $scope['group'] === $key);
        }, ARRAY_FILTER_USE_BOTH);

        if (empty($instansiMap)) {
            return ['columns' => [], 'rows' => [], 'total' => []];
        }

        $selects = ['upt.kota_id as kota_id'];
        foreach ($instansiMap as $key => $group) {
            $expr = $this->componentExpr($group['items']);
            $selects[] = "COALESCE(SUM({$expr}),0) as nominal_{$key}";
        }

        $query = $this->baseTransactionQuery($startDate, $endDate)
            ->leftJoin('reff_upt_samsat as upt', 'device.upt_samsat_id', '=', 'upt.id')
            ->groupBy('upt.kota_id')
            ->selectRaw(implode(', ', $selects));

        $queryRows = $this->applyAccessScope(self::applyPelimpahanScope($query))->get();

        $zeroValues = array_fill_keys(array_keys($instansiMap), 0);
        $kotaAxis = $this->getKotaAxis();

        $valuesByKota = [];
        foreach ($queryRows as $row) {
            $kotaId = $row->kota_id === null ? null : (int) $row->kota_id;
            if ($kotaId === null || ! isset($kotaAxis[$kotaId])) {
                continue;
            }
            $valuesByKota[$kotaId] ??= $zeroValues;
            foreach ($instansiMap as $key => $group) {
                $valuesByKota[$kotaId][$key] += (float) $row->{'nominal_'.$key};
            }
        }

        $columns = [];
        foreach ($instansiMap as $key => $group) {
            $columns[] = ['key' => $key, 'label' => $group['label']];
        }

        $tableRows = [];
        $total = $zeroValues;
        foreach ($kotaAxis as $kotaId => $label) {
            $values = $valuesByKota[$kotaId] ?? $zeroValues;
            foreach ($values as $key => $nominal) {
                $total[$key] += $nominal;
            }
            $tableRows[] = ['key' => (string) $kotaId, 'label' => $label, 'values' => $values];
        }

        return ['columns' => $columns, 'rows' => $tableRows, 'total' => $total];
    }

    /**
     * Matriks Opsen: asal (sttd.loket_kota_id, kab/kota loket pembayaran) x
     * tujuan (sttd.opsen_kota_id, kab/kota pemilik Opsen).
     */
    public function getDistribusiOpsenData($request): array
    {
        $scope = $this->receiverScope();
        if ($scope['group'] !== null && $scope['group'] !== 'kabkota') {
            return ['columns' => [], 'rows' => [], 'total' => [], 'penerima_options' => []];
        }

        $startDate = $request->startDate;
        $endDate = $request->endDate;
        $asalFilter = $request->asal ?: 'all';
        $penerimaFilter = $request->penerima ?: 'all';

        $expr = $this->componentExpr($this->instansiMap['kabkota']['items']);

        $query = $this->baseTransactionQuery($startDate, $endDate)
            ->whereNotNull('sttd.loket_kota_id')
            ->whereNotNull('sttd.opsen_kota_id')
            ->groupBy('sttd.loket_kota_id', 'sttd.opsen_kota_id')
            ->selectRaw("sttd.loket_kota_id as loket_kota_id, sttd.opsen_kota_id as opsen_kota_id, COALESCE(SUM({$expr}),0) as nominal");

        $queryRows = $this->applyAccessScope(self::applyPelimpahanScope($query))->get();

        $kotaAxis = $this->getKotaAxis();

        $nominalByKota = [];
        foreach ($queryRows as $row) {
            $tujuan = (int) $row->opsen_kota_id;
            $asal = (int) $row->loket_kota_id;
            if (! isset($kotaAxis[$tujuan]) || ! isset($kotaAxis[$asal])) {
                continue;
            }
            $nominalByKota[$asal][$tujuan] = ($nominalByKota[$asal][$tujuan] ?? 0) + (float) $row->nominal;
        }

        $columns = [];
        $total = [];
        foreach ($kotaAxis as $key => $label) {
            if ($scope['kota_id'] !== null && $scope['kota_id'] !== $key) {
                continue;
            }
            if ($penerimaFilter !== 'all' && (string) $penerimaFilter !== (string) $key) {
                continue;
            }
            $columns[] = ['key' => (string) $key, 'label' => $label];
            $total[(string) $key] = 0;
        }

        $rows = [];
        foreach ($kotaAxis as $asalKey => $asalLabel) {
            if ($asalFilter !== 'all' && (string) $asalFilter !== (string) $asalKey) {
                continue;
            }

            $values = [];
            foreach ($columns as $col) {
                $nominal = $nominalByKota[$asalKey][(int) $col['key']] ?? 0;
                $values[$col['key']] = $nominal;
                $total[$col['key']] += $nominal;
            }

            $rows[] = ['key' => (string) $asalKey, 'label' => $asalLabel, 'values' => $values];
        }

        return [
            'columns' => $columns,
            'rows' => $rows,
            'total' => $total,
            'penerima_options' => array_map(fn ($key, $label) => ['key' => (string) $key, 'label' => $label], array_keys($kotaAxis), array_values($kotaAxis)),
        ];
    }

    /**
     * "Rincian Pelimpahan Dana": satu baris per (kab/kota asal, instansi
     * penerima), termasuk pasangan bernilai Rp0, ditutup dengan baris pool
     * ("IA Dana Talangan") dan status keseimbangan (lebih/kurang/seimbang)
     * antara dana tertampung dan dana yang didistribusikan.
     *
     * no_rekening (nomor rekening tujuan) diambil langsung dari
     * instansi_receivers -- source lama mencocokkannya lewat nama
     * (accountNoByKotaName()/accountNoByReceiverId()) karena id/nama adalah
     * satu-satunya pengait yang tersedia di sana; di sini kota_id dan group
     * sudah FK langsung, jadi pencocokan nama tidak diperlukan.
     */
    public function getRincianPelimpahanData($request): array
    {
        $provinsi = $this->getDistribusiProvinsiData($request);

        $opsenRequest = clone $request;
        $opsenRequest->asal = 'all';
        $opsenRequest->penerima = 'all';
        $opsen = $this->getDistribusiOpsenData($opsenRequest);

        $accountByReceiverGroup = InstansiReceiver::whereIn('group', ['provinsi', 'jasaraharja', 'polda'])
            ->get(['group', 'account_no'])->pluck('account_no', 'group')->all();
        $accountByKotaId = InstansiReceiver::where('group', 'kabkota')->whereNotNull('kota_id')
            ->get(['kota_id', 'account_no'])->pluck('account_no', 'kota_id')->all();

        $opsenValuesByAsal = [];
        foreach ($opsen['rows'] as $opsenRow) {
            $opsenValuesByAsal[$opsenRow['key']] = $opsenRow['values'];
        }

        $rows = [];
        $totalNominalPelimpahan = 0;

        foreach (['provinsi', 'jasaraharja', 'polda'] as $group) {
            if (! array_key_exists($group, $provinsi['total'])) {
                continue;
            }
            $accountNo = $accountByReceiverGroup[$group] ?? null;

            foreach ($provinsi['rows'] as $row) {
                $nominal = $row['values'][$group] ?? 0;
                $totalNominalPelimpahan += $nominal;

                $rows[] = [
                    'no_rekening' => $accountNo,
                    'keterangan' => str_replace('{asal}', $row['label'], self::$keteranganFormat[$group]),
                    'dana_tertampung' => null,
                    'nominal_pelimpahan' => $nominal,
                ];
            }
        }

        $scope = $this->receiverScope();
        $asalRows = $scope['group'] === 'kabkota' ? $opsen['rows'] : $provinsi['rows'];
        foreach ($asalRows as $row) {
            $opsenValues = $opsenValuesByAsal[$row['key']] ?? [];

            foreach ($opsen['columns'] as $column) {
                $nominal = $opsenValues[$column['key']] ?? 0;
                $totalNominalPelimpahan += $nominal;

                $rows[] = [
                    'no_rekening' => $accountByKotaId[$column['key']] ?? null,
                    'keterangan' => str_replace(['{asal}', '{penerima}'], [$row['label'], $column['label']], self::$keteranganFormat['kabkota']),
                    'dana_tertampung' => null,
                    'nominal_pelimpahan' => $nominal,
                ];
            }
        }

        $danaTertampung = array_sum($provinsi['total']) + array_sum($opsen['total']);
        $noRekeningProvinsi = $accountByReceiverGroup['provinsi'] ?? null;

        array_unshift($rows, [
            'no_rekening' => $noRekeningProvinsi,
            'keterangan' => 'IA Dana Talangan EDC E-Samsat',
            'dana_tertampung' => $danaTertampung,
            'nominal_pelimpahan' => null,
        ]);

        $selisih = round($danaTertampung - $totalNominalPelimpahan, 2);
        $status = $selisih > 0 ? 'lebih' : ($selisih < 0 ? 'kurang' : 'seimbang');

        return [
            'rows' => $rows,
            'total_dana_tertampung' => $danaTertampung,
            'total_nominal_pelimpahan' => $totalNominalPelimpahan,
            'status' => $status,
        ];
    }
}
