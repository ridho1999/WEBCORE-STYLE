<?php

namespace CoreBank\Master\Modules\Base;

use CoreBank\Master\Modules\Base\Models\TransferTransaction;
use CoreBank\Master\Modules\Contracts\ModuleContract;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Padanan dari SummaryMerchantSummary di project lama — rekap jumlah &
 * nominal transaksi "sale" (service.service_group = 'sale') per merchant +
 * terminal + brand, dengan persentase keberhasilan. Pola sama dengan
 * LakupandaiSummaryModule di grup "transaction" (name_brand lewat
 * config_map 'id_brand_mobile'), bedanya hanya filter service di sini
 * berdasar service_group, bukan whitelist service_id.
 *
 * Laporan agregat (GROUP BY per merchant/terminal/brand) -- id sintetis
 * ROW_NUMBER() OVER (...) + fromSub(), pola yang sama dengan grup lain.
 */
class MerchantSummaryModule implements ModuleContract
{
    public function key(): string
    {
        return 'summary_merchant';
    }

    public function columns(): array
    {
        return [
            ['key' => 'kode_cabang', 'label' => 'Kode Cabang', 'order' => 1, 'format' => null, 'source' => null],
            ['key' => 'name_cabang', 'label' => 'Nama Cabang', 'order' => 2, 'format' => null, 'source' => null],
            ['key' => 'mid', 'label' => 'MID', 'order' => 3, 'format' => null, 'source' => null],
            ['key' => 'merchant_nm', 'label' => 'Nama Merchant', 'order' => 4, 'format' => null, 'source' => null],
            ['key' => 'tid', 'label' => 'TID', 'order' => 5, 'format' => null, 'source' => null],
            ['key' => 'name_brand', 'label' => 'Brand', 'order' => 6, 'format' => null, 'source' => null],
            ['key' => 'jml_total', 'label' => 'Jumlah Transaksi', 'order' => 7, 'format' => null, 'source' => null],
            ['key' => 'nominal_total', 'label' => 'Total Nominal', 'order' => 8, 'format' => 'currency', 'source' => null],
            ['key' => 'transaksi_berhasil_persen', 'label' => '% Berhasil', 'order' => 9, 'format' => 'percent', 'source' => null],
            ['key' => 'transaksi_gagal_persen', 'label' => '% Gagal', 'order' => 10, 'format' => 'percent', 'source' => null],
        ];
    }

    public function baseQuery(): Builder
    {
        $idBrandMobile = DB::table('config_map')->where('config_map_id', 'id_brand_mobile')->value('config_map_val') ?? '';

        $sub = DB::table('transfer_transaction as tt')
            ->join('service as s', 'tt.service_id', '=', 's.service_id')
            ->leftJoin('merchants as merchant', 'merchant.mid', '=', 'tt.mid')
            ->leftJoin('reff_cabang as rc', 'rc.id', '=', 'merchant.cabang_id')
            ->leftJoin('devices as d', 'd.id', '=', 'tt.device_id')
            ->where('s.service_group', 'sale')
            ->selectRaw("
                ROW_NUMBER() OVER (ORDER BY rc.kode_cabang, merchant.mid, tt.tid) as id,
                COALESCE(rc.kode_cabang, '-') as kode_cabang,
                COALESCE(rc.name_cabang, '-') as name_cabang,
                COALESCE(merchant.mid, '-') as mid,
                COALESCE(merchant.name, '-') as merchant_nm,
                COALESCE(NULLIF(tt.tid, ''), '-') as tid,
                (CASE WHEN CAST(d.device_brand_id AS TEXT) = '{$idBrandMobile}' THEN 'Mobile' ELSE '-' END) as name_brand,
                COUNT(*) as jml_total,
                SUM(tt.amount) as nominal_total,
                (100.0 * SUM(CASE WHEN tt.transaction_status_id = 0 THEN 1 ELSE 0 END) / COUNT(*)) as transaksi_berhasil_persen,
                (100.0 * SUM(CASE WHEN tt.transaction_status_id != 0 THEN 1 ELSE 0 END) / COUNT(*)) as transaksi_gagal_persen
            ")
            ->groupBy('rc.kode_cabang', 'rc.name_cabang', 'merchant.mid', 'merchant.name', 'tt.tid', 'd.device_brand_id');

        return TransferTransaction::query()->fromSub($sub, 'merchant_summary');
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
