<?php

namespace CoreBank\Master\Modules\Base;

use CoreBank\Master\Modules\Base\Models\TicketTransaction;
use CoreBank\Master\Modules\Contracts\ModuleContract;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Padanan dari SummaryTiketSummary di project lama — rekap jumlah/nominal
 * tiket berhasil & gagal per cabang/merchant/terminal/kategori-tiket.
 *
 * Sumber MASTER-nya punya pola "TODO-stub Summary" yang sama seperti grup
 * 5/6/8: titleColumns()/columns() masih berkomentar
 * "TODO: sesuaikan dengan kolom di database", dan query-nya menghitung
 * banyak breakdown ekstra (jml_onus/nominal_onus, jml_offus/nominal_offus,
 * jml_kredit/nominal_kredit, jml_qris/nominal_qris, jml_tunai/nominal_tunai,
 * jumlah, nominal, qty) yang TIDAK PERNAH diekspos lewat columns() yang
 * dideklarasikan -- hanya kontrak yang live (15 kolom di columns()) yang
 * diporting, bukan breakdown mati tersebut.
 *
 * transaksi_berhasil/transaksi_gagal di legacy dihitung dengan formula
 * yang diobfuscate (`ROUND(COUNT(...) * 0.1 * 1000 / COUNT(...), 2)`,
 * yang secara matematis identik dengan `100.0 * COUNT(...) / COUNT(...)`)
 * -- diporting dengan formula sederhana yang setara, konsisten dengan
 * cara modul Summary lain di tier ini menghitung persentase.
 *
 * Laporan agregat (GROUP BY per brand/cabang/merchant/terminal/kategori
 * tiket) -- id sintetis ROW_NUMBER() OVER (...) + fromSub().
 */
class TiketSummaryModule implements ModuleContract
{
    public function key(): string
    {
        return 'summary_tiket';
    }

    public function columns(): array
    {
        return [
            ['key' => 'kode_cabang', 'label' => 'Kode Cabang', 'order' => 1, 'format' => null, 'source' => null],
            ['key' => 'name_cabang', 'label' => 'Nama Cabang', 'order' => 2, 'format' => null, 'source' => null],
            ['key' => 'mid', 'label' => 'Merchant ID', 'order' => 3, 'format' => null, 'source' => null],
            ['key' => 'merchant_nm', 'label' => 'Nama Merchant', 'order' => 4, 'format' => null, 'source' => null],
            ['key' => 'tid', 'label' => 'Terminal ID', 'order' => 5, 'format' => null, 'source' => null],
            ['key' => 'tid_qris', 'label' => 'TID QRIS', 'order' => 6, 'format' => null, 'source' => null],
            ['key' => 'name_brand', 'label' => 'Brand', 'order' => 7, 'format' => null, 'source' => null],
            ['key' => 'keterangan_tiket', 'label' => 'Kategori Tiket', 'order' => 8, 'format' => null, 'source' => null],
            ['key' => 'keterangan_tiket_type', 'label' => 'Tipe Tiket', 'order' => 9, 'format' => null, 'source' => null],
            ['key' => 'qty_berhasil', 'label' => 'Jumlah Berhasil', 'order' => 10, 'format' => null, 'source' => null],
            ['key' => 'nominal_berhasil', 'label' => 'Nominal Berhasil', 'order' => 11, 'format' => 'currency', 'source' => null],
            ['key' => 'qty_gagal', 'label' => 'Jumlah Gagal', 'order' => 12, 'format' => null, 'source' => null],
            ['key' => 'nominal_gagal', 'label' => 'Nominal Gagal', 'order' => 13, 'format' => 'currency', 'source' => null],
            ['key' => 'transaksi_berhasil', 'label' => 'Transaksi Berhasil', 'order' => 14, 'format' => 'percent', 'source' => null],
            ['key' => 'transaksi_gagal', 'label' => 'Transaksi Gagal', 'order' => 15, 'format' => 'percent', 'source' => null],
        ];
    }

    public function baseQuery(): Builder
    {
        $idBrandMobile = DB::table('config_map')->where('config_map_id', 'id_brand_mobile')->value('config_map_val') ?? '';

        $sub = TicketTransaction::query()
            ->from('ticket_transaction as tt')
            ->leftJoin('merchants as merchant', 'merchant.mid', '=', 'tt.mid')
            ->leftJoin('reff_cabang as rc', 'rc.id', '=', 'merchant.cabang_id')
            ->leftJoin('ticket_transaction_detail as ttd', 'ttd.transaction_id', '=', 'tt.transaction_id')
            ->leftJoin('merchant_ticket_type as mtt', 'mtt.mttid', '=', 'ttd.mttid')
            ->leftJoin('reff_ticket as rt', 'rt.ticket_id', '=', 'mtt.ticket_id')
            ->leftJoin('reff_ticket_type as rtt', 'rtt.ticket_type_id', '=', 'mtt.ticket_type_id')
            ->leftJoin('devices as d', 'd.id', '=', 'tt.device_id')
            ->selectRaw("
                ROW_NUMBER() OVER (ORDER BY rc.kode_cabang, tt.mid, tt.tid) as id,
                COALESCE(rc.kode_cabang, '-') as kode_cabang,
                COALESCE(rc.name_cabang, '-') as name_cabang,
                COALESCE(tt.mid, '-') as mid,
                COALESCE(merchant.name, '-') as merchant_nm,
                COALESCE(NULLIF(tt.tid, ''), '-') as tid,
                COALESCE(NULLIF(d.tid_qris, ''), '-') as tid_qris,
                (CASE WHEN CAST(d.device_brand_id AS TEXT) = '{$idBrandMobile}' THEN 'MOBILE' ELSE 'EDC' END) as name_brand,
                COALESCE(rt.keterangan, '-') as keterangan_tiket,
                COALESCE(rtt.keterangan, '-') as keterangan_tiket_type,
                SUM(CASE WHEN tt.transaction_status_id = 0 THEN 1 ELSE 0 END) as qty_berhasil,
                SUM(CASE WHEN tt.transaction_status_id = 0 THEN ttd.qty * ttd.harga ELSE 0 END) as nominal_berhasil,
                SUM(CASE WHEN tt.transaction_status_id != 0 THEN 1 ELSE 0 END) as qty_gagal,
                SUM(CASE WHEN tt.transaction_status_id != 0 THEN ttd.qty * ttd.harga ELSE 0 END) as nominal_gagal,
                (100.0 * SUM(CASE WHEN tt.transaction_status_id = 0 THEN 1 ELSE 0 END) / COUNT(tt.id)) as transaksi_berhasil,
                (100.0 * SUM(CASE WHEN tt.transaction_status_id != 0 THEN 1 ELSE 0 END) / COUNT(tt.id)) as transaksi_gagal
            ")
            ->groupBy('d.device_brand_id', 'tt.tid', 'rc.kode_cabang', 'rc.name_cabang', 'merchant.name', 'rt.keterangan', 'rtt.keterangan', 'tt.mid', 'd.tid_qris');

        return TicketTransaction::query()->fromSub($sub, 'tiket_summary');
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
