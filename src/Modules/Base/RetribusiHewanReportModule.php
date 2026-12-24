<?php

namespace CoreBank\Master\Modules\Base;

use CoreBank\Master\Modules\Base\Models\GeneralRetribusiTransaction;
use CoreBank\Master\Modules\Contracts\ModuleContract;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Padanan dari LaporanRetribusiHewanReport di project lama — detail
 * transaksi retribusi hewan/ternak (reff_general.type_retribusi =
 * 'noncommon'): tiket per ekor (nomor/nama = nomor referensi & nama
 * pemilik/juragan), dengan jumlah tiket awal vs sisa belum terjual
 * (general_retribusi_transaction_checkout) dan no resi checkout yang bisa
 * lebih dari satu per transaksi (general_retribusi_checkout_batch,
 * digabung jadi satu string).
 *
 * Catatan koreksi dari project lama:
 * - Project lama meng-alias kolom "kategori" (rt.keterangan) dan "jenis"
 *   (rtt.keterangan) dengan key PHP yang SAMA ("keterangan") di
 *   columns() -- karena objek PHP tidak bisa punya dua properti bernama
 *   sama, salah satunya akan selalu tertimpa yang lain saat ditampilkan.
 *   Ini jelas bug penamaan, bukan desain yang disengaja (titleColumns()
 *   tetap mendeklarasikan "KATEGORI" dan "RETRIBUSI" sebagai dua kolom
 *   terpisah). Di sini dipakai key terpisah (kategori/jenis), konsisten
 *   dengan RetribusiCustomReportModule.
 * - Klasifikasi tipe_bayar project lama punya cabang terakhir ("payment_
 *   type_id = 8 AND BIN daerah -> Transaksi Kredit Bank Daerah") yang
 *   TIDAK PERNAH tercapai, karena payment_type_id = 8 sudah ditangkap
 *   oleh cabang "Kartu Kredit On/Off Us" sebelumnya dalam urutan CASE
 *   WHEN yang sama -- dead branch, tidak diporting.
 * - Join ke merchant_general_retribusi_type dari project lama memakai
 *   kondisi tambahan yang rumit (cocok dengan gtc.merchant_general_
 *   retribusi_type_id ATAU gtc-nya NULL) yang secara efektif hanya
 *   menjaga join tidak pecah saat belum ada baris checkout -- di sini
 *   disederhanakan jadi join biasa lewat ttd.merchant_general_retribusi_
 *   type_id saja, hasilnya sama untuk jalur data yang normal.
 *
 * Per baris (bukan agregat): `tt.id` langsung dipakai sebagai id
 * CursorPaginator.
 */
class RetribusiHewanReportModule implements ModuleContract
{
    public function key(): string
    {
        return 'laporan_retribusi_hewan';
    }

    public function columns(): array
    {
        return [
            ['key' => 'transaction_time', 'label' => 'Waktu Transaksi', 'order' => 1, 'format' => 'datetime', 'source' => null],
            ['key' => 'kode_cabang', 'label' => 'Kode Cabang', 'order' => 2, 'format' => null, 'source' => null],
            ['key' => 'merchant_nm', 'label' => 'Nama Merchant', 'order' => 3, 'format' => null, 'source' => null],
            ['key' => 'tid', 'label' => 'Terminal ID', 'order' => 4, 'format' => null, 'source' => null],
            ['key' => 'tid_qris', 'label' => 'TID QRIS', 'order' => 5, 'format' => null, 'source' => null],
            ['key' => 'name_brand', 'label' => 'Brand', 'order' => 6, 'format' => null, 'source' => null],
            ['key' => 'username', 'label' => 'Petugas', 'order' => 7, 'format' => null, 'source' => null],
            ['key' => 'nomor', 'label' => 'No. Referensi', 'order' => 8, 'format' => null, 'source' => null],
            ['key' => 'kategori', 'label' => 'Kategori', 'order' => 9, 'format' => null, 'source' => null],
            ['key' => 'jenis', 'label' => 'Retribusi', 'order' => 10, 'format' => null, 'source' => null],
            ['key' => 'nama', 'label' => 'Nama Juragan', 'order' => 11, 'format' => null, 'source' => null],
            ['key' => 'qty', 'label' => 'Jumlah', 'order' => 12, 'format' => null, 'source' => null],
            ['key' => 'remaining_qty', 'label' => 'Belum Terjual', 'order' => 13, 'format' => null, 'source' => null],
            ['key' => 'sale_count', 'label' => 'Terjual', 'order' => 14, 'format' => null, 'source' => null],
            ['key' => 'harga', 'label' => 'Harga', 'order' => 15, 'format' => 'currency', 'source' => null],
            ['key' => 'tipe_bayar', 'label' => 'Tipe Transaksi', 'order' => 16, 'format' => null, 'source' => null],
            ['key' => 'total_amount', 'label' => 'Jumlah Total', 'order' => 17, 'format' => 'currency', 'source' => null],
            ['key' => 'no_resi', 'label' => 'No Resi Transaksi', 'order' => 18, 'format' => null, 'source' => null],
            ['key' => 'resi_checkout', 'label' => 'No Resi Checkout', 'order' => 19, 'format' => null, 'source' => null],
            ['key' => 'transaction_status_desc', 'label' => 'Status', 'order' => 20, 'format' => null, 'source' => null],
        ];
    }

    public function baseQuery(): Builder
    {
        $idBrandMobile = DB::table('config_map')->where('config_map_id', 'id_brand_mobile')->value('config_map_val') ?? '';

        return GeneralRetribusiTransaction::query()
            ->from('general_retribusi_transaction as tt')
            ->leftJoin('general_retribusi_transaction_checkout as gtc', 'tt.transaction_id', '=', 'gtc.transaction_id')
            ->leftJoin('general_retribusi_transaction_detail as ttd', 'tt.transaction_id', '=', 'ttd.transaction_id')
            ->leftJoin('general_retribusi_checkout_batch as grcb', 'tt.transaction_id', '=', 'grcb.transaction_id')
            ->leftJoin('merchant_general_retribusi_type as mtt', 'mtt.id', '=', 'ttd.merchant_general_retribusi_type_id')
            ->leftJoin('reff_general as rt', 'mtt.general_id', '=', 'rt.general_id')
            ->leftJoin('reff_general_type as rtt', 'mtt.general_type_id', '=', 'rtt.general_type_id')
            ->leftJoin('reff_payment_type as rpt', 'rpt.payment_type_id', '=', 'tt.payment_type_id')
            ->leftJoin('merchants as merchant', 'merchant.mid', '=', 'tt.mid')
            ->leftJoin('reff_cabang as rc', 'rc.id', '=', 'merchant.cabang_id')
            ->leftJoin('users as u', 'u.username', '=', 'tt.user_uid')
            ->leftJoin('reff_transaction_status as rts', 'tt.transaction_status_id', '=', 'rts.transaction_status_id')
            ->leftJoin('devices as d', 'd.id', '=', 'tt.device_id')
            ->whereNotNull('rt.keterangan')
            ->where('rt.type_retribusi', '=', 'noncommon')
            ->groupBy('tt.id')
            ->selectRaw("
                tt.id as id,
                tt.mid,
                tt.transaction_time,
                COALESCE(rc.kode_cabang, '-') as kode_cabang,
                COALESCE(merchant.name, '-') as merchant_nm,
                COALESCE(NULLIF(tt.tid, ''), '-') as tid,
                COALESCE(NULLIF(d.tid_qris, ''), '-') as tid_qris,
                (CASE WHEN CAST(d.device_brand_id AS TEXT) = '{$idBrandMobile}' THEN 'MOBILE' ELSE 'EDC' END) as name_brand,
                COALESCE(u.username, '-') as username,
                COALESCE(tt.nomor, '0') as nomor,
                COALESCE(rt.keterangan, '-') as kategori,
                COALESCE(rtt.keterangan, '-') as jenis,
                COALESCE(tt.nama, '-') as nama,
                COALESCE(ttd.qty, 0) as qty,
                COALESCE(gtc.remaining_qty, 0) as remaining_qty,
                (COALESCE(gtc.original_qty, 0) - COALESCE(gtc.remaining_qty, 0)) as sale_count,
                COALESCE(gtc.harga, ttd.harga, 0) as harga,
                (CASE
                    WHEN rpt.payment_type_id = 2 AND tt.card_no LIKE '627653%' THEN 'Debit On Us'
                    WHEN rpt.payment_type_id = 2 THEN 'Debit Off Us'
                    WHEN rpt.payment_type_id = 8 AND tt.card_no LIKE '627653%' THEN 'Kartu Kredit On Us'
                    WHEN rpt.payment_type_id = 8 THEN 'Kartu Kredit Off Us'
                    WHEN rpt.payment_type_id = 4 THEN 'QRIS'
                    ELSE 'Tunai'
                END) as tipe_bayar,
                COALESCE(ttd.qty, 0) * COALESCE(gtc.harga, ttd.harga, 0) as total_amount,
                COALESCE(tt.no_resi, '-') as no_resi,
                COALESCE(GROUP_CONCAT(grcb.no_resi_checkout, ', '), '-') as resi_checkout,
                COALESCE(rts.transaction_status_desc, '-') as transaction_status_desc
            ");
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
            ['key' => 'tt.mid', 'label' => 'Merchant', 'type' => 'text'],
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
