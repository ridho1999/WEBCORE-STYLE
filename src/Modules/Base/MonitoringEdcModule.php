<?php

namespace CoreBank\Master\Modules\Base;

use CoreBank\Master\Modules\Base\Models\DevicePing;
use CoreBank\Master\Modules\Contracts\ModuleContract;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * Padanan dari MonitoringEdcMonitoring di project lama — log ping tiap
 * device (EDC), dengan status Online/Offline berdasarkan seberapa baru
 * ping terakhirnya, dan alasan unlink device jika ada.
 *
 * Per baris (BUKAN agregat, tidak di-dedup ke "ping terakhir per device")
 * -- source lama menampilkan setiap baris device_ping apa adanya sebagai
 * log historis, diurutkan per cabang lalu per waktu ping terbaru.
 * device_ping.id (real auto-increment) langsung dipakai sebagai id
 * CursorPaginator.
 *
 * Catatan:
 * - `reason` (App\Support\DeviceUnlinkReason di source lama) adalah shim
 *   introspeksi schema runtime untuk mendukung tenant lama yang belum
 *   punya kolom ini -- di sini dipilih langsung satu schema kanonik
 *   (kolom ada), konsisten dengan keputusan SamsatPaymentType::resolve()
 *   di grup 13.
 * - `last_transaction_date`/`last_transaction_time` adalah SATU nilai
 *   (dp.last_ping) yang dipecah PHP formatRow() jadi dua kolom kontrak
 *   terpisah (tanggal & jam) dengan fallback '-' saat null -- dihitung di
 *   SQL di sini karena sistem format kolom tier ini (`'format' =>
 *   'date'`) tidak punya varian "jam saja".
 * - `status` (CASE last_ping >= NOW()-60menit) dihitung dengan window
 *   waktu PHP (Carbon::now()->subMinutes(60)) sebagai parameter terikat,
 *   bukan NOW() SQL-side, supaya bisa diuji secara deterministik.
 * - `location`: source lama pakai Postgres CONCAT(lat, ', ', lon), yang
 *   memperlakukan NULL sebagai string kosong (jadi lat/lon yang cuma
 *   salah satu terisi tetap tampil sebagian, mis. "12.5, "). Di sini
 *   disederhanakan: kalau salah satu kosong, tampilkan '-' saja --
 *   perbedaan kecil yang disengaja, bukan isu portabilitas SQL.
 * - `action` (dropdown "Check Lokasi" terenkripsi) murni UI, tidak
 *   diporting.
 * - Filter di query() asli SELURUHNYA dikomentari (tidak pernah aktif di
 *   produksi) -- filters() di sini sengaja kosong, sama seperti
 *   RekapSummaryModule di grup 15.
 */
class MonitoringEdcModule implements ModuleContract
{
    public function key(): string
    {
        return 'monitoring_edc';
    }

    public function columns(): array
    {
        return [
            ['key' => 'sn', 'label' => 'Nomor Serial', 'order' => 1, 'format' => null, 'source' => null],
            ['key' => 'kode_cabang', 'label' => 'Kode Cabang', 'order' => 2, 'format' => null, 'source' => null],
            ['key' => 'name_cabang', 'label' => 'Nama Cabang', 'order' => 3, 'format' => null, 'source' => null],
            ['key' => 'mid', 'label' => 'ID Merchant', 'order' => 4, 'format' => null, 'source' => null],
            ['key' => 'merchant_nm', 'label' => 'Nama Merchant', 'order' => 5, 'format' => null, 'source' => null],
            ['key' => 'location', 'label' => 'Location', 'order' => 6, 'format' => null, 'source' => null],
            ['key' => 'last_transaction_date', 'label' => 'Tanggal Online Terakhir', 'order' => 7, 'format' => null, 'source' => null],
            ['key' => 'last_transaction_time', 'label' => 'Waktu Online Terakhir', 'order' => 8, 'format' => null, 'source' => null],
            ['key' => 'reason', 'label' => 'Alasan Unlink', 'order' => 9, 'format' => null, 'source' => null],
            ['key' => 'status', 'label' => 'Status EDC', 'order' => 10, 'format' => null, 'source' => null],
        ];
    }

    public function baseQuery(): Builder
    {
        $onlineSince = Carbon::now()->subMinutes(60);

        return DevicePing::query()
            ->from('device_ping as dp')
            ->leftJoin('devices as d', 'd.id', '=', 'dp.device_id')
            ->leftJoin('merchants as merchant', 'merchant.mid', '=', 'd.merchant_mid')
            ->leftJoin('reff_cabang as rc', 'rc.id', '=', 'merchant.cabang_id')
            ->selectRaw("
                dp.id as id,
                COALESCE(rc.kode_cabang, '-') as kode_cabang,
                COALESCE(rc.name_cabang, '-') as name_cabang,
                COALESCE(merchant.name, '-') as merchant_nm,
                COALESCE(NULLIF(d.merchant_mid, ''), '-') as mid,
                COALESCE(NULLIF(d.serial_number, ''), '-') as sn,
                CASE WHEN dp.lat IS NULL OR dp.lon IS NULL THEN '-' ELSE (dp.lat || ', ' || dp.lon) END as location,
                CASE WHEN dp.last_ping IS NULL THEN '-' ELSE strftime('%d-%m-%Y', dp.last_ping) END as last_transaction_date,
                CASE WHEN dp.last_ping IS NULL THEN '-' ELSE strftime('%H:%M:%S', dp.last_ping) END as last_transaction_time,
                COALESCE(d.reason, '-') as reason,
                CASE WHEN dp.last_ping >= ? THEN 'Online' ELSE 'Offline' END as status
            ", [$onlineSince])
            ->orderBy('rc.kode_cabang')
            ->orderByDesc('dp.last_ping');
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
        return [];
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
