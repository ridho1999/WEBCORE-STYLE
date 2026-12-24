<?php

namespace CoreBank\Master\Modules\Base;

use CoreBank\Master\Modules\Base\Models\TransferTransaction;
use CoreBank\Master\Modules\Contracts\ModuleContract;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Padanan dari SummaryFeeBasedMdrSummary di project lama — rekap yang sama
 * persis dengan FeebasedMdrReportModule (lihat komentar di sana untuk makna
 * tiap kategori fee), tapi dikelompokkan per CABANG+KOTA (bukan per
 * merchant/terminal/brand), ditambah total_merchant (jumlah merchant unik).
 */
class FeeBasedMdrSummaryModule implements ModuleContract
{
    public function key(): string
    {
        return 'summary_feebased_mdr';
    }

    public function columns(): array
    {
        return [
            ['key' => 'kode_cabang', 'label' => 'Kode Cabang', 'order' => 1, 'format' => null, 'source' => null],
            ['key' => 'name_cabang', 'label' => 'Nama Cabang', 'order' => 2, 'format' => null, 'source' => null],
            ['key' => 'kode_dati', 'label' => 'Kode Dati', 'order' => 3, 'format' => null, 'source' => null],
            ['key' => 'total_merchant', 'label' => 'Jumlah Merchant', 'order' => 4, 'format' => null, 'source' => null],
            ['key' => 'total_on_us', 'label' => 'Jumlah On Us', 'order' => 5, 'format' => null, 'source' => null],
            ['key' => 'amount_on_us', 'label' => 'Nominal On Us', 'order' => 6, 'format' => 'currency', 'source' => null],
            ['key' => 'fee_on_us', 'label' => 'Fee On Us', 'order' => 7, 'format' => 'currency', 'source' => null],
            ['key' => 'total_off_us', 'label' => 'Jumlah Off Us', 'order' => 8, 'format' => null, 'source' => null],
            ['key' => 'amount_off_us', 'label' => 'Nominal Off Us', 'order' => 9, 'format' => 'currency', 'source' => null],
            ['key' => 'fee_off_us', 'label' => 'Fee Off Us', 'order' => 10, 'format' => 'currency', 'source' => null],
            ['key' => 'total_qris', 'label' => 'Jumlah QRIS', 'order' => 11, 'format' => null, 'source' => null],
            ['key' => 'amount_qris', 'label' => 'Nominal QRIS', 'order' => 12, 'format' => 'currency', 'source' => null],
            ['key' => 'fee_qris', 'label' => 'Fee QRIS', 'order' => 13, 'format' => 'currency', 'source' => null],
            ['key' => 'total_credit', 'label' => 'Jumlah Kredit', 'order' => 14, 'format' => null, 'source' => null],
            ['key' => 'amount_credit', 'label' => 'Nominal Kredit', 'order' => 15, 'format' => 'currency', 'source' => null],
            ['key' => 'fee_credit', 'label' => 'Fee Kredit', 'order' => 16, 'format' => 'currency', 'source' => null],
        ];
    }

    public function baseQuery(): Builder
    {
        $binNtt = DB::table('config_map')->where('config_map_id', 'bin_ntt')->value('config_map_val') ?? '';
        $qrisNtt = DB::table('config_map')->where('config_map_id', 'qris_ntt')->value('config_map_val') ?? '';

        $sub = DB::table('transfer_transaction as tt')
            ->leftJoin('merchants as merchant', 'merchant.mid', '=', 'tt.mid')
            ->leftJoin('reff_business_type as rbt', 'rbt.id', '=', 'merchant.business_type_id')
            ->leftJoin('reff_cabang as rc', 'rc.id', '=', 'merchant.cabang_id')
            ->leftJoin('reff_kota as rk', 'rk.id', '=', 'rc.kota_id')
            ->where('tt.transaction_status_id', 0)
            ->selectRaw("
                ROW_NUMBER() OVER (ORDER BY rc.kode_cabang, rk.kode_dati) as id,
                COALESCE(rc.kode_cabang, '-') as kode_cabang,
                COALESCE(rc.name_cabang, '-') as name_cabang,
                COALESCE(rk.kode_dati, '-') as kode_dati,
                COUNT(DISTINCT tt.mid) as total_merchant,
                SUM(CASE WHEN tt.service_id = '800001' AND tt.card_no LIKE '{$binNtt}%' THEN 1 ELSE 0 END) as total_on_us,
                SUM(CASE WHEN tt.service_id = '800001' AND tt.card_no LIKE '{$binNtt}%' THEN tt.amount ELSE 0 END) as amount_on_us,
                SUM(CASE WHEN tt.service_id = '800001' AND tt.card_no LIKE '{$binNtt}%' THEN 0.0015 * tt.amount ELSE 0 END) as fee_on_us,
                SUM(CASE WHEN tt.service_id = '800001' AND tt.card_no NOT LIKE '{$binNtt}%' THEN 1 ELSE 0 END) as total_off_us,
                SUM(CASE WHEN tt.service_id = '800001' AND tt.card_no NOT LIKE '{$binNtt}%' THEN tt.amount ELSE 0 END) as amount_off_us,
                SUM(CASE WHEN tt.service_id = '800001' AND tt.card_no NOT LIKE '{$binNtt}%' THEN 0.0045 * tt.amount ELSE 0 END) as fee_off_us,
                SUM(CASE WHEN tt.service_id = '800031' THEN 1 ELSE 0 END) as total_qris,
                SUM(CASE WHEN tt.service_id = '800031' THEN tt.amount ELSE 0 END) as amount_qris,
                SUM(CASE
                    WHEN tt.service_id = '800031' AND tt.bit48 LIKE '%{$qrisNtt}%' AND rbt.id != 1 THEN rbt.percentage * tt.amount
                    WHEN tt.service_id = '800031' AND tt.bit48 LIKE '%{$qrisNtt}%' AND rbt.id = 1 AND tt.amount > 500000 THEN rbt.percentage * tt.amount
                    WHEN tt.service_id = '800031' AND tt.bit48 NOT LIKE '%{$qrisNtt}%' THEN 0.0045 * tt.amount
                    ELSE 0
                END) as fee_qris,
                SUM(CASE WHEN tt.service_id = '800081' THEN 1 ELSE 0 END) as total_credit,
                SUM(CASE WHEN tt.service_id = '800081' THEN tt.amount ELSE 0 END) as amount_credit,
                SUM(CASE WHEN tt.service_id = '800081' THEN 0.02 * tt.amount ELSE 0 END) as fee_credit
            ")
            ->groupBy('rc.kode_cabang', 'rc.name_cabang', 'rk.kode_dati');

        return TransferTransaction::query()->fromSub($sub, 'feebased_mdr_summary');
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
