<?php

namespace CoreBank\Master\Modules\Base;

use CoreBank\Master\Modules\Base\Models\ParkTransaction;
use CoreBank\Master\Modules\Contracts\ModuleContract;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Padanan dari LaporanParkMembershipReport di project lama — detail
 * transaksi parkir pelanggan berlangganan (park_membership), dengan nama
 * pelanggan dan jangka waktu langganan. period_desc dibentuk dari
 * park_membership_period.period_count (tabel yang sudah ada menyimpan
 * angka periode dalam bulan, bukan teks deskripsi siap pakai seperti
 * project lama).
 *
 * Catatan: sama seperti ParkirReportModule, klasifikasi "tipe_bayar" yang
 * dihitung di base query project lama tidak pernah muncul di
 * titleColumns()/columns() laporan ini -- tidak diporting.
 *
 * Per baris (bukan agregat): `pt.id` langsung dipakai sebagai id
 * CursorPaginator.
 */
class ParkMembershipReportModule implements ModuleContract
{
    public function key(): string
    {
        return 'laporan_park_membership';
    }

    public function columns(): array
    {
        return [
            ['key' => 'transaction_time', 'label' => 'Waktu Transaksi', 'order' => 1, 'format' => 'datetime', 'source' => null],
            ['key' => 'kode_cabang', 'label' => 'Kode Cabang', 'order' => 2, 'format' => null, 'source' => null],
            ['key' => 'merchant_nm', 'label' => 'Nama Merchant', 'order' => 3, 'format' => null, 'source' => null],
            ['key' => 'member_name', 'label' => 'Nama Pelanggan', 'order' => 4, 'format' => null, 'source' => null],
            ['key' => 'park_type_nm', 'label' => 'Tipe Parkir', 'order' => 5, 'format' => null, 'source' => null],
            ['key' => 'period_desc', 'label' => 'Jangka Waktu Berlangganan', 'order' => 6, 'format' => null, 'source' => null],
            ['key' => 'username', 'label' => 'Petugas', 'order' => 7, 'format' => null, 'source' => null],
            ['key' => 'tid', 'label' => 'Terminal ID', 'order' => 8, 'format' => null, 'source' => null],
            ['key' => 'tid_qris', 'label' => 'TID QRIS', 'order' => 9, 'format' => null, 'source' => null],
            ['key' => 'name_brand', 'label' => 'Brand', 'order' => 10, 'format' => null, 'source' => null],
            ['key' => 'time_in', 'label' => 'Waktu Masuk', 'order' => 11, 'format' => 'datetime', 'source' => null],
            ['key' => 'time_out', 'label' => 'Waktu Keluar', 'order' => 12, 'format' => 'datetime', 'source' => null],
            ['key' => 'vehicle_type_nm', 'label' => 'Kendaraan', 'order' => 13, 'format' => null, 'source' => null],
            ['key' => 'plat_no', 'label' => 'Plat No', 'order' => 14, 'format' => null, 'source' => null],
            ['key' => 'payment_type_nm', 'label' => 'Jenis Transaksi', 'order' => 15, 'format' => null, 'source' => null],
            ['key' => 'transaction_status_desc', 'label' => 'Status', 'order' => 16, 'format' => null, 'source' => null],
            ['key' => 'amount', 'label' => 'Jumlah', 'order' => 17, 'format' => 'currency', 'source' => null],
        ];
    }

    public function baseQuery(): Builder
    {
        $idBrandMobile = DB::table('config_map')->where('config_map_id', 'id_brand_mobile')->value('config_map_val') ?? '';

        return ParkTransaction::query()
            ->from('park_transaction as pt')
            ->leftJoin('merchants as merchant', 'merchant.mid', '=', 'pt.mid')
            ->leftJoin('park_membership as pm', 'pt.member_id', '=', 'pm.id')
            ->leftJoin('park_membership_period as pmp', 'pm.membership_period_id', '=', 'pmp.id')
            ->leftJoin('reff_cabang as rc', 'rc.id', '=', 'merchant.cabang_id')
            ->leftJoin('users as u', 'u.username', '=', 'pt.user_uid')
            ->leftJoin('reff_transaction_status as rts', 'pt.transaction_status_id', '=', 'rts.transaction_status_id')
            ->leftJoin('reff_park_type as rpkt', 'rpkt.park_type_id', '=', 'pt.park_type')
            ->leftJoin('reff_vehicle_type as rvt', 'rvt.id', '=', 'pt.vehicle_type_id')
            ->leftJoin('reff_payment_type as rpt', 'pt.payment_type_id', '=', 'rpt.payment_type_id')
            ->leftJoin('devices as d', 'd.id', '=', 'pt.device_id')
            ->selectRaw("
                pt.id as id,
                pt.mid,
                pt.transaction_time,
                COALESCE(rc.kode_cabang, '-') as kode_cabang,
                COALESCE(merchant.name, '-') as merchant_nm,
                COALESCE(pm.member_name, '-') as member_name,
                COALESCE(rpkt.park_type_nm, '-') as park_type_nm,
                (CASE WHEN pmp.period_count IS NOT NULL THEN pmp.period_count || ' Bulan' ELSE '-' END) as period_desc,
                COALESCE(u.username, '-') as username,
                COALESCE(NULLIF(pt.tid, ''), '-') as tid,
                COALESCE(NULLIF(d.tid_qris, ''), '-') as tid_qris,
                (CASE WHEN CAST(d.device_brand_id AS TEXT) = '{$idBrandMobile}' THEN 'MOBILE' ELSE 'EDC' END) as name_brand,
                pt.time_in,
                pt.time_out,
                COALESCE(rvt.name, '-') as vehicle_type_nm,
                COALESCE(pt.plat_no, '-') as plat_no,
                COALESCE(NULLIF(pt.amount, 0), 0) as amount,
                COALESCE(rpt.payment_type_nm, '-') as payment_type_nm,
                COALESCE(rts.transaction_status_desc, '-') as transaction_status_desc
            ")
            ->orderBy('rc.kode_cabang')
            ->orderByDesc('pt.transaction_time');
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
            ['key' => 'pt.mid', 'label' => 'Merchant', 'type' => 'text'],
            ['key' => 'pt.plat_no', 'label' => 'Plat No', 'type' => 'text'],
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
