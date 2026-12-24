<?php

namespace CoreBank\Master\Modules\Base;

use CoreBank\Master\Modules\Base\Models\TransaksiParameter;
use CoreBank\Master\Modules\Contracts\ModuleContract;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Padanan dari LaporanStatusMerchantMonitoring di project lama — status
 * kesehatan tiap merchant/device: omzet harian, omzet bulan lalu, dan
 * rata-rata omzet bulanan tahun berjalan, dengan status kategori
 * (GAGAL/PESIMIS/RATA-RATA/OPTIMIS) dari ambang batas
 * reff_transaksi_parameter.
 *
 * Agregat (GROUP BY per merchant+device -- satu merchant dengan beberapa
 * TID/device menghasilkan beberapa baris) + fromSub() untuk id sintetis
 * ROW_NUMBER() dan menghitung `status` dari kolom amount_rerata yang
 * sudah dimaterialisasi (tidak bisa mereferensikan alias SUM(...) di
 * SELECT list yang sama -- pola sama seperti RekapSummaryModule grup 15).
 *
 * Catatan penting: BERBEDA dengan RekapSummaryModule (grup 15), binding
 * ambang batas di sini TIDAK disilangkan -- source lama mengambil
 * ['pesimis'=>.., 'ratarata'=>.., 'optimis'=>..] langsung dengan
 * pluck('fee_parameter','name_parameter'), jadi pesimis/ratarata/optimis
 * di sini benar-benar berarti sesuai namanya. Ini menguatkan bahwa
 * persilangan di RekapSummaryModule adalah bug satu file, bukan konvensi
 * proyek lama -- jadi di sini diporting apa adanya TANPA persilangan.
 *
 * amount_daily pakai DATE(t.transaction_time) BETWEEN
 * startDate AND endDate (padanan Postgres `::date BETWEEN`, bukan
 * perbandingan string/timestamp mentah) -- TIDAK kena bug "hari ini
 * terkecualikan" seperti RekapSummaryModule karena cast ::date di source
 * lama menormalkan ke perbandingan tanggal murni, bukan timestamp.
 * amount_monthly pakai EXTRACT(MONTH/YEAR) dari BULAN LALU (fixed,
 * bukan filter) -- diporting via strftime('%m'/'%Y', ...).
 *
 * Filter startDate/endDate (yang di source lama benar-benar mengubah
 * jendela waktu amount_daily sebelum agregasi) TIDAK bisa diporting lewat
 * mekanisme filter generik tier ini begitu query dibungkus fromSub()
 * (sama seperti filter tanggal StatusTrxReportModule grup 14) -- filter
 * 'merchant'=>'merchant.mid' TETAP bisa diporting (unqualified `mid`,
 * karena GROUP BY sudah per-mid, filter pasca-agregasi di situ identik
 * hasilnya dengan filter pra-agregasi). Filter 'kota'=>'merchant.kota'
 * dihilangkan (merchants tidak punya kolom kota datar, hanya kota_id --
 * sama seperti grup 10).
 *
 * created_at/close_at diekspos mentah dengan format 'date' (bukan
 * diformat PHP 'd-m-Y' manual); amount_daily/amount_monthly/amount_rerata
 * diekspos mentah dengan format 'currency' (bukan string "Rp ..." manual);
 * `status` (label kategori) dihitung di SQL karena label itu SENDIRI
 * adalah nilai kontrak yang hidup (bukan sekadar badge HTML presentasi),
 * konsisten dengan HunianTransaksi grup 10.
 *
 * Catatan teknis (bukan soal portasi bisnis): ambang batas di CASE
 * status dibungkus CAST(? AS REAL). Tanpa ini, perbandingan terhadap
 * amount_rerata (kolom hasil fromSub dua lapis, tanpa declared type)
 * bisa salah di SQLite -- nilai PHP yang bukan integer murni (mis. hasil
 * `(float) ...`) dibind PDO sebagai string, dan SQLite membandingkan
 * kolom tanpa-affinity vs parameter bertipe TEXT memakai urutan kelas
 * tipe (NUMERIC selalu lebih kecil dari TEXT, berapa pun nilainya),
 * bukan nilai numeriknya. CAST memaksa kedua sisi dibandingkan sebagai
 * angka. Murni isu typing driver test SQLite, tidak mengubah logika
 * bisnis apa pun.
 */
class StatusMerchantReportModule implements ModuleContract
{
    public function key(): string
    {
        return 'laporan_status_merchant';
    }

    public function columns(): array
    {
        return [
            ['key' => 'name_cabang', 'label' => 'Cabang', 'order' => 1, 'format' => null, 'source' => null],
            ['key' => 'kode_cabang', 'label' => 'Kode Cabang', 'order' => 2, 'format' => null, 'source' => null],
            ['key' => 'tid', 'label' => 'Terminal ID', 'order' => 3, 'format' => null, 'source' => null],
            ['key' => 'mid', 'label' => 'MID', 'order' => 4, 'format' => null, 'source' => null],
            ['key' => 'merchant_nm', 'label' => 'Nama Merchant', 'order' => 5, 'format' => null, 'source' => null],
            ['key' => 'model', 'label' => 'Type Mesin', 'order' => 6, 'format' => null, 'source' => null],
            ['key' => 'created_at', 'label' => 'Tanggal Buka', 'order' => 7, 'format' => 'date', 'source' => null],
            ['key' => 'close_at', 'label' => 'Tanggal Tutup', 'order' => 8, 'format' => 'date', 'source' => null],
            ['key' => 'amount_daily', 'label' => 'Transaksi Harian', 'order' => 9, 'format' => 'currency', 'source' => null],
            ['key' => 'amount_monthly', 'label' => 'Transaksi Bulanan', 'order' => 10, 'format' => 'currency', 'source' => null],
            ['key' => 'amount_rerata', 'label' => 'Transaksi Rata-rata', 'order' => 11, 'format' => 'currency', 'source' => null],
            ['key' => 'status', 'label' => 'Status', 'order' => 12, 'format' => null, 'source' => null],
        ];
    }

    public function baseQuery(): Builder
    {
        $startDate = Carbon::now()->startOfDay()->toDateString();
        $endDate = Carbon::now()->endOfDay()->toDateString();

        $lastMonth = Carbon::now()->subMonth();

        $startYear = Carbon::now()->startOfYear()->toDateString();
        $endYear = Carbon::now()->toDateString();
        $countMonth = Carbon::now()->month;

        $parameters = TransaksiParameter::whereIn('name_parameter', ['pesimis', 'ratarata', 'optimis'])
            ->pluck('fee_parameter', 'name_parameter');
        $pesimis = (float) ($parameters['pesimis'] ?? 0);
        $ratarata = (float) ($parameters['ratarata'] ?? 0);
        $optimis = (float) ($parameters['optimis'] ?? 0);

        $perMerchant = DB::table('merchants as merchant')
            ->leftJoin('transaction as t', 'merchant.mid', '=', 't.mid')
            ->leftJoin('reff_cabang as rc', 'rc.id', '=', 'merchant.cabang_id')
            ->leftJoin('devices as d', 'd.id', '=', 't.device_id')
            ->selectRaw('
                merchant.created_at, merchant.close_at, merchant.mid,
                COALESCE(rc.kode_cabang, \'-\') as kode_cabang,
                COALESCE(rc.name_cabang, \'-\') as name_cabang,
                COALESCE(merchant.name, \'-\') as merchant_nm,
                COALESCE(d.terminal_id, \'-\') as tid,
                COALESCE(d.model, \'-\') as model,
                SUM(CASE
                        WHEN t.transaction_status_id = 0
                        AND DATE(t.transaction_time) BETWEEN ? AND ?
                        THEN t.amount ELSE 0
                END) as amount_daily,
                SUM(CASE
                        WHEN t.transaction_status_id = 0
                        AND strftime(\'%m\', t.transaction_time) = ?
                        AND strftime(\'%Y\', t.transaction_time) = ?
                        THEN t.amount ELSE 0
                END) as amount_monthly,
                SUM(CASE
                        WHEN t.transaction_status_id = 0
                        AND DATE(t.transaction_time) BETWEEN ? AND ?
                        THEN t.amount ELSE 0
                END) / NULLIF(?, 0) as amount_rerata
            ', [
                $startDate, $endDate,
                sprintf('%02d', $lastMonth->month), (string) $lastMonth->year,
                $startYear, $endYear, $countMonth,
            ])
            ->groupBy(
                'merchant.created_at', 'merchant.close_at', 'merchant.mid', 'merchant.name',
                'rc.kode_cabang', 'rc.name_cabang', 'd.terminal_id', 'd.model',
            );

        $withStatus = DB::query()
            ->fromSub($perMerchant, 'msm')
            ->selectRaw('
                ROW_NUMBER() OVER (ORDER BY msm.merchant_nm) as id,
                msm.name_cabang, msm.kode_cabang, msm.tid, msm.mid, msm.merchant_nm, msm.model,
                msm.created_at, msm.close_at, msm.amount_daily, msm.amount_monthly, msm.amount_rerata,
                CASE
                    WHEN msm.amount_rerata < CAST(? AS REAL) THEN \'GAGAL\'
                    WHEN msm.amount_rerata >= CAST(? AS REAL) AND msm.amount_rerata < CAST(? AS REAL) THEN \'PESIMIS\'
                    WHEN msm.amount_rerata >= CAST(? AS REAL) AND msm.amount_rerata < CAST(? AS REAL) THEN \'RATA-RATA\'
                    ELSE \'OPTIMIS\'
                END as status
            ', [$pesimis, $pesimis, $ratarata, $ratarata, $optimis]);

        // Anchor TransaksiParameter (bukan Merchant) -- Merchant pakai
        // SoftDeletes, yang menambahkan global scope
        // "merchants.deleted_at IS NULL" otomatis; begitu dibungkus
        // fromSub() alias hasil akhirnya bukan lagi tabel "merchants",
        // jadi scope itu pecah (kolom tidak ditemukan). TransaksiParameter
        // tidak punya scope semacam ini, konsisten dengan anchor model
        // "sekadar untuk scaffolding ::query()" di modul agregat lain.
        return TransaksiParameter::query()->fromSub($withStatus, 'laporan_status_merchant');
    }

    public function slots(): array
    {
        return ['header_actions' => [], 'extra_columns' => [], 'extra_filters' => []];
    }

    public function formFields(): array
    {
        return [];
    }

    public function filters(): array
    {
        return [
            [
                'key' => 'mid',
                'label' => 'Merchant',
                'type' => 'text',
            ],
        ];
    }

    public function actions(): array
    {
        return ['create' => false, 'update' => false, 'delete' => false, 'export' => false, 'import' => false];
    }

    public function customActions(): array
    {
        return [];
    }
}
