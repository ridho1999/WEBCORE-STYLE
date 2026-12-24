<?php

namespace CoreBank\Master\Modules\Base;

use CoreBank\Master\Modules\Base\Models\TransferTransaction;
use CoreBank\Master\Modules\Contracts\ModuleContract;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Padanan dari LaporanFeebasedMdrReport di project lama — rekap jumlah/nominal/
 * fee MDR per merchant+terminal+brand, dipecah 4 kategori: on-us (BIN NTT,
 * service debit 800001), off-us (BIN lain, service 800001), QRIS (service
 * 800031, fee bertingkat lewat reff_business_type.percentage kecuali kondisi
 * khusus), dan kredit (service 800081, fee flat 2%). Nilai BIN (bin_ntt,
 * qris_ntt) dan tarif fee dipertahankan APA ADANYA dari project lama —
 * konstanta bisnis, bukan yang ditebak ulang.
 *
 * Laporan agregat (GROUP BY per merchant/terminal/brand) tanpa id alami —
 * dibungkus fromSub() + id sintetis ROW_NUMBER() OVER (...), pola yang sama
 * dengan grup "transaction".
 */
class FeebasedMdrReportModule implements ModuleContract
{
    public function key(): string
    {
        return 'laporan_feebased_mdr';
    }

    public function columns(): array
    {
        return [
            ['key' => 'kode_cabang', 'label' => 'Kode Cabang', 'order' => 1, 'format' => null, 'source' => null],
            ['key' => 'name_cabang', 'label' => 'Nama Cabang', 'order' => 2, 'format' => null, 'source' => null],
            ['key' => 'merchant_nm', 'label' => 'Nama Merchant', 'order' => 3, 'format' => null, 'source' => null],
            ['key' => 'mid', 'label' => 'MID', 'order' => 4, 'format' => null, 'source' => null],
            ['key' => 'tid', 'label' => 'TID', 'order' => 5, 'format' => null, 'source' => null],
            ['key' => 'name_brand', 'label' => 'Brand', 'order' => 6, 'format' => null, 'source' => null],
            ['key' => 'total_on_us', 'label' => 'Jumlah On Us', 'order' => 7, 'format' => null, 'source' => null],
            ['key' => 'amount_on_us', 'label' => 'Nominal On Us', 'order' => 8, 'format' => 'currency', 'source' => null],
            ['key' => 'fee_on_us', 'label' => 'Fee On Us', 'order' => 9, 'format' => 'currency', 'source' => null],
            ['key' => 'total_off_us', 'label' => 'Jumlah Off Us', 'order' => 10, 'format' => null, 'source' => null],
            ['key' => 'amount_off_us', 'label' => 'Nominal Off Us', 'order' => 11, 'format' => 'currency', 'source' => null],
            ['key' => 'fee_off_us', 'label' => 'Fee Off Us', 'order' => 12, 'format' => 'currency', 'source' => null],
            ['key' => 'total_qris', 'label' => 'Jumlah QRIS', 'order' => 13, 'format' => null, 'source' => null],
            ['key' => 'amount_qris', 'label' => 'Nominal QRIS', 'order' => 14, 'format' => 'currency', 'source' => null],
            ['key' => 'fee_qris', 'label' => 'Fee QRIS', 'order' => 15, 'format' => 'currency', 'source' => null],
            ['key' => 'total_credit', 'label' => 'Jumlah Kredit', 'order' => 16, 'format' => null, 'source' => null],
            ['key' => 'amount_credit', 'label' => 'Nominal Kredit', 'order' => 17, 'format' => 'currency', 'source' => null],
            ['key' => 'fee_credit', 'label' => 'Fee Kredit', 'order' => 18, 'format' => 'currency', 'source' => null],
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
            ->leftJoin('devices as d', 'd.id', '=', 'tt.device_id')
            ->leftJoin('device_brands as db2', 'db2.id', '=', 'd.device_brand_id')
            ->where('tt.transaction_status_id', 0)
            ->selectRaw("
                ROW_NUMBER() OVER (ORDER BY rc.kode_cabang, merchant.mid, tt.tid, d.device_brand_id) as id,
                COALESCE(rc.kode_cabang, '-') as kode_cabang,
                COALESCE(rc.name_cabang, '-') as name_cabang,
                COALESCE(merchant.name, '-') as merchant_nm,
                COALESCE(merchant.mid, '-') as mid,
                COALESCE(tt.tid, '-') as tid,
                COALESCE(db2.name, '-') as name_brand,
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
            ->groupBy('rc.kode_cabang', 'rc.name_cabang', 'merchant.name', 'merchant.mid', 'tt.tid', 'db2.name');

        return TransferTransaction::query()->fromSub($sub, 'feebased_mdr_report');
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
