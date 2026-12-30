<?php

namespace CoreBank\Master\Modules\Base;

use CoreBank\Master\Modules\Base\Models\ReffRetribution;
use CoreBank\Master\Modules\Contracts\ModuleContract;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Padanan dari BaseMerchantPassiveReport di project lama -- merchant yang
 * masih berstatus aktif (status='active') tapi tidak ada transaksi (atau
 * transaksi terakhirnya) lebih dari 3 bulan, dengan reopen_at (jika ada
 * dan lebih baru dari transaksi terakhir) dianggap sebagai aktivitas
 * terbaru -- persis logika source lama (last transaksi ATAU reopen_at,
 * mana yang lebih baru; kalau tidak ada keduanya, pakai created_at).
 *
 * Disederhanakan: TIDAK memakai Cache::remember 5 menit seperti source
 * lama (alasan performa atas ~11 juta baris transaksi produksi) -- di
 * luar cakupan batch ini, query langsung.
 *
 * Anchor ReffRetribution::query() (BUKAN Merchant::query()) sebelum
 * fromSub() -- Merchant pakai SoftDeletes yang menambah global scope
 * "merchants.deleted_at IS NULL"; begitu dibungkus fromSub() alias
 * hasilnya bukan lagi tabel "merchants" jadi scope itu pecah (kolom
 * tidak ditemukan). Pola sama persis seperti anchor TransaksiParameter
 * di StatusMerchantReportModule.
 */
class MerchantPassiveModule implements ModuleContract
{
    public function key(): string
    {
        return 'merchant_passive';
    }

    public function columns(): array
    {
        return [
            ['key' => 'mid', 'label' => 'ID Merchant', 'order' => 1, 'format' => null, 'source' => null],
            ['key' => 'merchant_nm', 'label' => 'Nama Merchant', 'order' => 2, 'format' => null, 'source' => null],
            ['key' => 'nmid', 'label' => 'NMID', 'order' => 3, 'format' => null, 'source' => null],
            ['key' => 'last_activity_at', 'label' => 'Aktivitas Terakhir', 'order' => 4, 'format' => 'date', 'source' => null],
        ];
    }

    public function baseQuery(): Builder
    {
        $threshold = Carbon::now()->subMonths(3)->format('Y-m-d H:i:s');

        $lastTrx = DB::table('transaction')
            ->select('mid', DB::raw('MAX(transaction_time) as last_transaction_time'))
            ->groupBy('mid');

        $perMerchant = DB::table('merchants as m')
            ->leftJoinSub($lastTrx, 'lt', 'lt.mid', '=', 'm.mid')
            ->whereNull('m.deleted_at')
            ->where('m.status', 'active')
            ->selectRaw('
                m.id as id, m.mid, m.name as merchant_nm, m.nmid,
                CASE
                    WHEN lt.last_transaction_time IS NULL AND m.reopen_at IS NULL THEN m.created_at
                    WHEN lt.last_transaction_time IS NULL THEN m.reopen_at
                    WHEN m.reopen_at IS NULL THEN lt.last_transaction_time
                    ELSE MAX(lt.last_transaction_time, m.reopen_at)
                END as last_activity_at
            ');

        return ReffRetribution::query()
            ->fromSub($perMerchant, 'merchant_passive')
            ->where('last_activity_at', '<', $threshold)
            ->orderBy('last_activity_at');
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
            ['key' => 'mid', 'label' => 'ID Merchant', 'type' => 'text'],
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
