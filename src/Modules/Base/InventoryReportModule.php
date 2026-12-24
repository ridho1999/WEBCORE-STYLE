<?php

namespace CoreBank\Master\Modules\Base;

use CoreBank\Master\Modules\Base\Models\Device;
use CoreBank\Master\Modules\Contracts\ModuleContract;
use Illuminate\Database\Eloquent\Builder;

/**
 * Padanan dari LaporanInventoryReport di project lama -- daftar seluruh
 * device (EDC) sebagai inventaris, satu baris per device (BUKAN agregat),
 * dengan brand, merchant, dan cabang yang terpasang (jika ada).
 *
 * device.id (PK asli) langsung dipakai sebagai id CursorPaginator --
 * join ke devices/merchants/reff_cabang semuanya 1:1 (lewat merchant_mid
 * dan cabang_id), jadi tidak ada duplikasi baris.
 *
 * Catatan:
 * - Kolom "serial" di baseQuery() source lama adalah duplikat dari "sn"
 *   (sama-sama device.sn) dan tidak pernah dipakai di titleColumns()/
 *   columns() -- dihilangkan sebagai dead code, hanya "sn" yang diporting.
 * - Kolom "action" (dropdown "Device History" dengan device_id yang
 *   di-Crypt::encryptString()) murni UI/navigasi, tidak diporting --
 *   konsisten dengan setiap modul lain di tier ini yang actions() selalu
 *   all-false (read-only).
 * - Method badge() di source lama didefinisikan tapi TIDAK PERNAH dipanggil
 *   di formatRow() manapun -- dead code, tidak diporting.
 * - Filter di query() asli SELURUHNYA dikomentari (tidak pernah aktif di
 *   produksi) -- filters() di sini sengaja kosong, sama seperti
 *   RekapSummaryModule (grup 15) dan MonitoringEdcModule (grup 16).
 * - Urutan baris (brand -> mid null terakhir -> sn) dipertahankan persis
 *   dari source lama.
 * - device_brands/merchants/reff_cabang semuanya sudah ada dari modul
 *   bisnis/grup sebelumnya -- tidak ada perubahan schema untuk modul ini.
 */
class InventoryReportModule implements ModuleContract
{
    public function key(): string
    {
        return 'laporan_inventory';
    }

    public function columns(): array
    {
        return [
            ['key' => 'sn', 'label' => 'Serial Number', 'order' => 1, 'format' => null, 'source' => null],
            ['key' => 'imei', 'label' => 'IMEI', 'order' => 2, 'format' => null, 'source' => null],
            ['key' => 'model', 'label' => 'Model', 'order' => 3, 'format' => null, 'source' => null],
            ['key' => 'name_brand', 'label' => 'Brand', 'order' => 4, 'format' => null, 'source' => null],
            ['key' => 'tid', 'label' => 'Terminal ID', 'order' => 5, 'format' => null, 'source' => null],
            ['key' => 'tid_qris', 'label' => 'TID QRIS', 'order' => 6, 'format' => null, 'source' => null],
            ['key' => 'kode_cabang', 'label' => 'Kode Cabang', 'order' => 7, 'format' => null, 'source' => null],
            ['key' => 'name_cabang', 'label' => 'Nama Cabang', 'order' => 8, 'format' => null, 'source' => null],
            ['key' => 'mid', 'label' => 'Merchant ID', 'order' => 9, 'format' => null, 'source' => null],
            ['key' => 'merchant_nm', 'label' => 'Nama Merchant', 'order' => 10, 'format' => null, 'source' => null],
            ['key' => 'nmid', 'label' => 'MID QRIS', 'order' => 11, 'format' => null, 'source' => null],
        ];
    }

    public function baseQuery(): Builder
    {
        return Device::query()
            ->from('devices as d')
            ->leftJoin('merchants as merchant', 'merchant.mid', '=', 'd.merchant_mid')
            ->leftJoin('reff_cabang as rc', 'rc.id', '=', 'merchant.cabang_id')
            ->leftJoin('device_brands as rb', 'rb.id', '=', 'd.device_brand_id')
            ->selectRaw("
                d.id as id,
                COALESCE(NULLIF(d.serial_number, ''), '-') as sn,
                COALESCE(NULLIF(d.imei, ''), '-') as imei,
                COALESCE(d.model, '-') as model,
                COALESCE(rb.name, '-') as name_brand,
                COALESCE(NULLIF(d.terminal_id, ''), '-') as tid,
                COALESCE(NULLIF(d.tid_qris, ''), '-') as tid_qris,
                COALESCE(d.merchant_mid, '-') as mid,
                COALESCE(NULLIF(merchant.nmid, ''), '-') as nmid,
                COALESCE(merchant.name, '-') as merchant_nm,
                COALESCE(rc.kode_cabang, '-') as kode_cabang,
                COALESCE(rc.name_cabang, '-') as name_cabang
            ")
            ->orderBy('rb.name')
            ->orderByRaw('CASE WHEN d.merchant_mid IS NULL THEN 1 ELSE 0 END')
            ->orderBy('d.merchant_mid')
            ->orderBy('d.serial_number');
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
