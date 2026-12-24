<?php

namespace CoreBank\Master\Modules\Base;

use CoreBank\Master\Modules\Base\Models\TransferTransaction;
use CoreBank\Master\Modules\Contracts\ModuleContract;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Padanan dari SummaryPenjualanSummary di project lama — rekap penjualan per
 * merchant, dipecah per payment_type_id (1=tunai, 2=debit, 3=kredit,
 * 4=qris -- kode dipertahankan apa adanya dari project lama), dengan debit
 * dipecah lagi on-us/off-us berdasar BIN kartu diawali '606058' (konstanta
 * bisnis dari project lama, bukan ditebak ulang). merchants.nmid dan
 * merchants.kota_id (lewat reff_kota.kode_dati) ikut ditampilkan.
 *
 * Laporan agregat (GROUP BY per merchant) -- id sintetis
 * ROW_NUMBER() OVER (...) + fromSub().
 */
class PenjualanSummaryModule implements ModuleContract
{
    public function key(): string
    {
        return 'summary_penjualan';
    }

    public function columns(): array
    {
        return [
            ['key' => 'kode_cabang', 'label' => 'Kode Cabang', 'order' => 1, 'format' => null, 'source' => null],
            ['key' => 'name_cabang', 'label' => 'Nama Cabang', 'order' => 2, 'format' => null, 'source' => null],
            ['key' => 'kode_dati', 'label' => 'Kode Dati', 'order' => 3, 'format' => null, 'source' => null],
            ['key' => 'mid', 'label' => 'MID', 'order' => 4, 'format' => null, 'source' => null],
            ['key' => 'merchant_nm', 'label' => 'Nama Merchant', 'order' => 5, 'format' => null, 'source' => null],
            ['key' => 'nmid', 'label' => 'NMID', 'order' => 6, 'format' => null, 'source' => null],
            ['key' => 'jml_tunai', 'label' => 'Jumlah Tunai', 'order' => 7, 'format' => null, 'source' => null],
            ['key' => 'nominal_tunai', 'label' => 'Nominal Tunai', 'order' => 8, 'format' => 'currency', 'source' => null],
            ['key' => 'jml_debit_onus', 'label' => 'Jumlah Debit On Us', 'order' => 9, 'format' => null, 'source' => null],
            ['key' => 'nominal_debit_onus', 'label' => 'Nominal Debit On Us', 'order' => 10, 'format' => 'currency', 'source' => null],
            ['key' => 'jml_debit_offus', 'label' => 'Jumlah Debit Off Us', 'order' => 11, 'format' => null, 'source' => null],
            ['key' => 'nominal_debit_offus', 'label' => 'Nominal Debit Off Us', 'order' => 12, 'format' => 'currency', 'source' => null],
            ['key' => 'jml_kredit', 'label' => 'Jumlah Kredit', 'order' => 13, 'format' => null, 'source' => null],
            ['key' => 'nominal_kredit', 'label' => 'Nominal Kredit', 'order' => 14, 'format' => 'currency', 'source' => null],
            ['key' => 'jml_qris', 'label' => 'Jumlah QRIS', 'order' => 15, 'format' => null, 'source' => null],
            ['key' => 'nominal_qris', 'label' => 'Nominal QRIS', 'order' => 16, 'format' => 'currency', 'source' => null],
            ['key' => 'jml_total', 'label' => 'Jumlah Total', 'order' => 17, 'format' => null, 'source' => null],
            ['key' => 'nominal_total', 'label' => 'Nominal Total', 'order' => 18, 'format' => 'currency', 'source' => null],
        ];
    }

    public function baseQuery(): Builder
    {
        $sub = DB::table('transfer_transaction as tt')
            ->leftJoin('merchants as merchant', 'merchant.mid', '=', 'tt.mid')
            ->leftJoin('reff_cabang as rc', 'rc.id', '=', 'merchant.cabang_id')
            ->leftJoin('reff_kota as rk', 'rk.id', '=', 'merchant.kota_id')
            ->where('tt.transaction_status_id', 0)
            ->whereNotNull('tt.payment_type_id')
            ->selectRaw("
                ROW_NUMBER() OVER (ORDER BY rc.kode_cabang, merchant.mid) as id,
                COALESCE(rc.kode_cabang, '-') as kode_cabang,
                COALESCE(rc.name_cabang, '-') as name_cabang,
                COALESCE(rk.kode_dati, '-') as kode_dati,
                COALESCE(merchant.mid, '-') as mid,
                COALESCE(merchant.name, '-') as merchant_nm,
                COALESCE(merchant.nmid, '-') as nmid,
                SUM(CASE WHEN tt.payment_type_id = 1 THEN 1 ELSE 0 END) as jml_tunai,
                SUM(CASE WHEN tt.payment_type_id = 1 THEN tt.amount ELSE 0 END) as nominal_tunai,
                SUM(CASE WHEN tt.payment_type_id = 2 AND tt.card_no LIKE '606058%' THEN 1 ELSE 0 END) as jml_debit_onus,
                SUM(CASE WHEN tt.payment_type_id = 2 AND tt.card_no LIKE '606058%' THEN tt.amount ELSE 0 END) as nominal_debit_onus,
                SUM(CASE WHEN tt.payment_type_id = 2 AND tt.card_no NOT LIKE '606058%' THEN 1 ELSE 0 END) as jml_debit_offus,
                SUM(CASE WHEN tt.payment_type_id = 2 AND tt.card_no NOT LIKE '606058%' THEN tt.amount ELSE 0 END) as nominal_debit_offus,
                SUM(CASE WHEN tt.payment_type_id = 3 THEN 1 ELSE 0 END) as jml_kredit,
                SUM(CASE WHEN tt.payment_type_id = 3 THEN tt.amount ELSE 0 END) as nominal_kredit,
                SUM(CASE WHEN tt.payment_type_id = 4 THEN 1 ELSE 0 END) as jml_qris,
                SUM(CASE WHEN tt.payment_type_id = 4 THEN tt.amount ELSE 0 END) as nominal_qris,
                COUNT(*) as jml_total,
                SUM(tt.amount) as nominal_total
            ")
            ->groupBy('rc.kode_cabang', 'rc.name_cabang', 'rk.kode_dati', 'merchant.mid', 'merchant.name', 'merchant.nmid');

        return TransferTransaction::query()->fromSub($sub, 'penjualan_summary');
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
