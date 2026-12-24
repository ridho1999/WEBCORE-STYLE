<?php

namespace CoreBank\Master\Modules\Base;

use CoreBank\Master\Modules\Base\Models\WasteBilling;
use CoreBank\Master\Modules\Contracts\ModuleContract;
use Illuminate\Database\Eloquent\Builder;

/**
 * Padanan dari LaporanBillingSampahReport di project lama — daftar
 * tagihan sampah per anggota.
 *
 * Catatan: project lama menampilkan teks "Diputihkan" sebagai pengganti
 * total_amount/total_billing_penalty saat billing_status_id = 4 --
 * sama seperti BillingMarketReportModule (grup 5), ini adalah substitusi
 * presentasi di formatRow(), bukan transformasi data. Di sini nilai
 * numerik asli tetap diekspos apa adanya bersama billing_status_id,
 * biarkan lapisan UI yang memutuskan cara menampilkan status
 * "diputihkan". Kolom `action` (dropdown link terenkripsi untuk aksi
 * "Penalty Waiver") adalah murni UI dan tidak diporting, konsisten
 * dengan kolom CRUD-action lain di tier ini.
 *
 * Per baris (bukan agregat): `wb.id` langsung dipakai sebagai id
 * CursorPaginator.
 */
class BillingSampahReportModule implements ModuleContract
{
    public function key(): string
    {
        return 'laporan_billing_sampah';
    }

    public function columns(): array
    {
        return [
            ['key' => 'create_billing_date', 'label' => 'Tanggal Billing', 'order' => 1, 'format' => 'date', 'source' => null],
            ['key' => 'kode_cabang', 'label' => 'Kode Cabang', 'order' => 2, 'format' => null, 'source' => null],
            ['key' => 'merchant_nm', 'label' => 'Nama Merchant', 'order' => 3, 'format' => null, 'source' => null],
            ['key' => 'member_nm', 'label' => 'Waste Member', 'order' => 4, 'format' => null, 'source' => null],
            ['key' => 'self_assesment_cubic_size', 'label' => 'Kubik Sampah', 'order' => 5, 'format' => null, 'source' => null],
            ['key' => 'self_assesment_amount', 'label' => 'Tagihan Baru', 'order' => 6, 'format' => 'currency', 'source' => null],
            ['key' => 'total_amount', 'label' => 'Tunggakan', 'order' => 7, 'format' => 'currency', 'source' => null],
            ['key' => 'total_billing_penalty', 'label' => 'Denda', 'order' => 8, 'format' => 'currency', 'source' => null],
            ['key' => 'self_assesment_notes', 'label' => 'Notes', 'order' => 9, 'format' => null, 'source' => null],
            ['key' => 'billing_status_id', 'label' => 'Status', 'order' => 10, 'format' => null, 'source' => null],
            ['key' => 'billing_status_name', 'label' => 'Keterangan Status', 'order' => 11, 'format' => null, 'source' => null],
        ];
    }

    public function baseQuery(): Builder
    {
        return WasteBilling::query()
            ->from('waste_billing as wb')
            ->leftJoin('billing_detail as bd', 'bd.id', '=', 'wb.billing_detail_id')
            ->leftJoin('waste_member as wm', 'wm.id', '=', 'wb.waste_member_id')
            ->leftJoin('merchants as merchant', 'merchant.mid', '=', 'wm.mid')
            ->leftJoin('reff_cabang as rc', 'rc.id', '=', 'merchant.cabang_id')
            ->leftJoin('reff_billing_status as rbs', 'rbs.billing_status_id', '=', 'wb.billing_status_id')
            ->selectRaw("
                wb.id as id,
                wb.create_billing_date,
                COALESCE(rc.kode_cabang, '-') as kode_cabang,
                COALESCE(merchant.name, '-') as merchant_nm,
                COALESCE(wm.member_nm, '-') as member_nm,
                COALESCE(bd.self_assesment_notes, '-') as self_assesment_notes,
                COALESCE(bd.self_assesment_cubic_size, 0) as self_assesment_cubic_size,
                COALESCE(bd.self_assesment_amount, 0) as self_assesment_amount,
                COALESCE(bd.total_amount, 0) as total_amount,
                COALESCE(bd.total_billing_penalty, 0) as total_billing_penalty,
                wb.billing_status_id,
                COALESCE(rbs.billing_status_translate, '-') as billing_status_name
            ")
            ->orderBy('rc.kode_cabang')
            ->orderByDesc('wb.create_billing_date');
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
            ['key' => 'wb.billing_status_id', 'label' => 'Status', 'type' => 'text'],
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
