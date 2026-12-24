<?php

namespace CoreBank\Master\Modules\Base;

use CoreBank\Master\Modules\Base\Models\PasarBilling;
use CoreBank\Master\Modules\Contracts\ModuleContract;
use Illuminate\Database\Eloquent\Builder;

/**
 * Padanan dari LaporanBillingMarketReport di project lama — daftar tagihan
 * pasar (billing) per toko. billing_status_id ikut diekspos apa adanya
 * (termasuk status "diputihkan" 4/5/6) supaya lapisan tampilan yang
 * memutuskan menampilkan teks "Diputihkan" -- angka tagihan/tunggakan/denda
 * sendiri tetap data asli (bukan di-null-kan), karena mengganti nilai jadi
 * teks "Diputihkan" di project lama murni presentasi, bukan transformasi
 * data.
 *
 * Catatan: kolom "action" (dropdown detail pemutihan dengan link terenkripsi)
 * murni UI -- tidak dibawa ke sini, sama seperti kolom action di modul CRUD
 * lain di package ini (lihat CrudActionService/precedent modul Config/Ref).
 *
 * Per baris (bukan agregat): `pb.id` langsung dipakai sebagai id
 * CursorPaginator.
 */
class BillingMarketReportModule implements ModuleContract
{
    public function key(): string
    {
        return 'laporan_billing_market';
    }

    public function columns(): array
    {
        return [
            ['key' => 'create_billing_date', 'label' => 'Tanggal Billing', 'order' => 1, 'format' => 'date', 'source' => null],
            ['key' => 'kode_cabang', 'label' => 'Kode Cabang', 'order' => 2, 'format' => null, 'source' => null],
            ['key' => 'merchant_nm', 'label' => 'Nama Merchant', 'order' => 3, 'format' => null, 'source' => null],
            ['key' => 'toko_nm', 'label' => 'Toko', 'order' => 4, 'format' => null, 'source' => null],
            ['key' => 'self_assesment_cubic_size', 'label' => 'Petak Toko', 'order' => 5, 'format' => null, 'source' => null],
            ['key' => 'self_assesment_amount', 'label' => 'Tagihan Baru', 'order' => 6, 'format' => null, 'source' => null],
            ['key' => 'total_amount', 'label' => 'Tunggakan', 'order' => 7, 'format' => null, 'source' => null],
            ['key' => 'total_billing_penalty', 'label' => 'Denda', 'order' => 8, 'format' => null, 'source' => null],
            ['key' => 'reason_penalty', 'label' => 'Alasan Pemutihan Denda', 'order' => 9, 'format' => null, 'source' => null],
            ['key' => 'reason_penalty_and_billing', 'label' => 'Alasan Pemutihan Tagihan Dan Denda', 'order' => 10, 'format' => null, 'source' => null],
            ['key' => 'reason_fine_and_penalty', 'label' => 'Alasan Pemutihan Tunggakan Dan Denda', 'order' => 11, 'format' => null, 'source' => null],
            ['key' => 'billing_status_translate', 'label' => 'Status', 'order' => 12, 'format' => null, 'source' => null],
        ];
    }

    public function baseQuery(): Builder
    {
        return PasarBilling::query()
            ->from('pasar_billing as pb')
            ->leftJoin('billing_detail as bd', 'bd.id', '=', 'pb.billing_detail_id')
            ->leftJoin('toko as t', 't.id', '=', 'pb.toko_id')
            ->leftJoin('merchants as merchant', 'merchant.mid', '=', 't.mid')
            ->leftJoin('reff_cabang as rc', 'rc.id', '=', 'merchant.cabang_id')
            ->leftJoin('reff_billing_status as rbs', 'rbs.billing_status_id', '=', 'pb.billing_status_id')
            ->selectRaw("
                pb.id as id,
                pb.create_billing_date,
                COALESCE(rc.kode_cabang, '-') as kode_cabang,
                COALESCE(merchant.name, '-') as merchant_nm,
                COALESCE(t.toko_nm, '-') as toko_nm,
                COALESCE(bd.self_assesment_notes, '-') as self_assesment_notes,
                COALESCE(bd.reason_fine_and_penalty, '-') as reason_fine_and_penalty,
                COALESCE(bd.reason_penalty, '-') as reason_penalty,
                COALESCE(bd.reason_penalty_and_billing, '-') as reason_penalty_and_billing,
                COALESCE(bd.self_assesment_cubic_size, 0) as self_assesment_cubic_size,
                COALESCE(bd.self_assesment_amount, 0) as self_assesment_amount,
                COALESCE(bd.total_amount, 0) as total_amount,
                COALESCE(bd.total_billing_penalty, 0) as total_billing_penalty,
                pb.billing_status_id,
                COALESCE(rbs.billing_status_translate, '-') as billing_status_translate
            ")
            ->orderByDesc('pb.create_billing_date');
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
            ['key' => 'pb.billing_status_id', 'label' => 'Status', 'type' => 'text'],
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
