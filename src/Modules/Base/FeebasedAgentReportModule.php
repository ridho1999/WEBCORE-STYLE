<?php

namespace CoreBank\Master\Modules\Base;

use CoreBank\Master\Modules\Base\Models\PurchaseTransaction;
use CoreBank\Master\Modules\Contracts\ModuleContract;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Padanan dari LaporanFeebasedAgentReport di project lama — rekap jumlah
 * transaksi/nominal/fee/pembagian fee (bank NTT vs agen) per merchant +
 * terminal, dibatasi ke whitelist produk fee-based agent
 * ('TSELPRE','DTSEL','XLPRE','PLNPRA' -- konstanta bisnis dari project
 * lama, dipertahankan apa adanya) dan hanya transaksi sukses
 * (transaction_status_id = 0).
 *
 * Laporan agregat (GROUP BY per merchant/terminal) -- id sintetis
 * ROW_NUMBER() OVER (...) + fromSub().
 */
class FeebasedAgentReportModule implements ModuleContract
{
    private const PRODUCT_GROUP_WHITELIST = ['TSELPRE', 'DTSEL', 'XLPRE', 'PLNPRA'];

    public function key(): string
    {
        return 'laporan_feebased_agent';
    }

    public function columns(): array
    {
        return [
            ['key' => 'kode_cabang', 'label' => 'Kode Cabang', 'order' => 1, 'format' => null, 'source' => null],
            ['key' => 'name_cabang', 'label' => 'Nama Cabang', 'order' => 2, 'format' => null, 'source' => null],
            ['key' => 'merchant_nm', 'label' => 'Nama Merchant', 'order' => 3, 'format' => null, 'source' => null],
            ['key' => 'mid', 'label' => 'MID', 'order' => 4, 'format' => null, 'source' => null],
            ['key' => 'tid', 'label' => 'TID', 'order' => 5, 'format' => null, 'source' => null],
            ['key' => 'total', 'label' => 'Transaksi', 'order' => 6, 'format' => null, 'source' => null],
            ['key' => 'amount', 'label' => 'Nominal', 'order' => 7, 'format' => 'currency', 'source' => null],
            ['key' => 'fee', 'label' => 'By Admin', 'order' => 8, 'format' => 'currency', 'source' => null],
            ['key' => 'nett_mdr', 'label' => 'Fee Bank NTT', 'order' => 9, 'format' => 'currency', 'source' => null],
            ['key' => 'fee_agent', 'label' => 'Fee Agen', 'order' => 10, 'format' => 'currency', 'source' => null],
        ];
    }

    public function baseQuery(): Builder
    {
        $sub = DB::table('purchase_transaction as pt')
            ->leftJoin('merchants as merchant', 'merchant.mid', '=', 'pt.mid')
            ->leftJoin('reff_cabang as rc', 'rc.id', '=', 'merchant.cabang_id')
            ->whereIn('pt.product_group_id', self::PRODUCT_GROUP_WHITELIST)
            ->where('pt.transaction_status_id', 0)
            ->selectRaw('
                ROW_NUMBER() OVER (ORDER BY rc.kode_cabang, merchant.mid, pt.tid) as id,
                COALESCE(rc.kode_cabang, \'-\') as kode_cabang,
                COALESCE(rc.name_cabang, \'-\') as name_cabang,
                COALESCE(merchant.name, \'-\') as merchant_nm,
                COALESCE(merchant.mid, \'-\') as mid,
                COALESCE(pt.tid, \'-\') as tid,
                COUNT(DISTINCT pt.transaction_id) as total,
                SUM(pt.amount) as amount,
                SUM(pt.fee) as fee,
                SUM(pt.nett_mdr) as nett_mdr,
                SUM(pt.fee_agent) as fee_agent
            ')
            ->groupBy('rc.kode_cabang', 'rc.name_cabang', 'merchant.mid', 'merchant.name', 'pt.tid');

        return PurchaseTransaction::query()->fromSub($sub, 'feebased_agent_report');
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
