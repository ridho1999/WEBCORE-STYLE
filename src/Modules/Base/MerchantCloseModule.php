<?php

namespace CoreBank\Master\Modules\Base;

use CoreBank\Master\Modules\Base\Models\Merchant;
use CoreBank\Master\Modules\Contracts\ModuleContract;
use Illuminate\Database\Eloquent\Builder;

/**
 * Padanan dari BaseMerchantCloseReport di project lama -- daftar merchant
 * yang sedang ditutup (status='inactive', bukan terhapus). Report-tier,
 * read-only -- aksi buka-kembali merchant (open_merchant di
 * MerchantCloseHandler lama) belum diporting di batch ini, konsisten
 * dengan precedent modul Monitoring/Report lain (actions semua false).
 *
 * merchants.deleted_at IS NULL otomatis lewat global scope SoftDeletes
 * pada model Merchant -- tidak perlu filter eksplisit tambahan.
 */
class MerchantCloseModule implements ModuleContract
{
    public function key(): string
    {
        return 'merchant_close';
    }

    public function columns(): array
    {
        return [
            ['key' => 'mid', 'label' => 'ID Merchant', 'order' => 1, 'format' => null, 'source' => null],
            ['key' => 'name', 'label' => 'Nama Merchant', 'order' => 2, 'format' => null, 'source' => null],
            ['key' => 'nmid', 'label' => 'NMID', 'order' => 3, 'format' => null, 'source' => null],
            ['key' => 'close_reason', 'label' => 'Alasan Tutup', 'order' => 4, 'format' => null, 'source' => null],
        ];
    }

    public function baseQuery(): Builder
    {
        return Merchant::query()->where('status', 'inactive');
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
