<?php

namespace CoreBank\Master\Modules\Base;

use CoreBank\Master\Modules\Base\Models\LakupandaiLimit;
use CoreBank\Master\Modules\Contracts\ModuleContract;
use Illuminate\Database\Eloquent\Builder;

/**
 * Padanan bersih dari LimitLakupandaiConfig/reff_lakupandai_limit di
 * project lama — batas minimal/maksimal/kelipatan transaksi per jenis
 * transaksi Lakupandai. Satu-satunya dari 6 kelas "Config" lama yang
 * murni katalog CRUD sederhana tanpa FK atau koneksi DB lain; lima
 * lainnya (AuditTrail, AuditTrailEdc, BillerFormField, BillerFormSchema,
 * MenuManagement) sengaja belum dibangun — lihat laporan ke user.
 */
class LimitLakupandaiModule implements ModuleContract
{
    public function key(): string
    {
        return 'limit_lakupandai';
    }

    public function columns(): array
    {
        return [
            ['key' => 'transaction_type', 'label' => 'Jenis Transaksi', 'order' => 1, 'format' => null, 'source' => null],
            ['key' => 'min_amount', 'label' => 'Min. Transaksi (Rp)', 'order' => 2, 'format' => null, 'source' => null],
            ['key' => 'max_amount', 'label' => 'Maks. Transaksi (Rp)', 'order' => 3, 'format' => null, 'source' => null],
            ['key' => 'multiple_of', 'label' => 'Kelipatan Transaksi (Rp)', 'order' => 4, 'format' => null, 'source' => null],
            ['key' => 'is_active', 'label' => 'Status', 'order' => 5, 'format' => null, 'source' => null],
            ['key' => 'created_at', 'label' => 'Dibuat', 'order' => 6, 'format' => 'datetime', 'source' => null],
        ];
    }

    public function baseQuery(): Builder
    {
        return LakupandaiLimit::query();
    }

    public function slots(): array
    {
        return ['header_actions' => [], 'extra_columns' => [], 'extra_filters' => []];
    }

    public function formFields(): array
    {
        return [
            ['key' => 'transaction_type', 'label' => 'Jenis Transaksi', 'type' => 'text', 'order' => 1, 'rules' => ['required', 'string', 'max:255', 'unique:reff_lakupandai_limit,transaction_type']],
            ['key' => 'min_amount', 'label' => 'Min. Transaksi (Rp)', 'type' => 'text', 'order' => 2, 'rules' => ['required', 'numeric', 'min:0']],
            ['key' => 'max_amount', 'label' => 'Maks. Transaksi (Rp)', 'type' => 'text', 'order' => 3, 'rules' => ['required', 'numeric', 'gte:min_amount']],
            ['key' => 'multiple_of', 'label' => 'Kelipatan Transaksi (Rp)', 'type' => 'text', 'order' => 4, 'rules' => ['required', 'numeric', 'min:1']],
            ['key' => 'is_active', 'label' => 'Status', 'type' => 'select', 'order' => 5, 'source' => [1 => 'Aktif', 0 => 'Nonaktif'], 'rules' => ['required', 'boolean']],
        ];
    }

    public function filters(): array
    {
        return [
            ['key' => 'transaction_type', 'label' => 'Jenis Transaksi', 'type' => 'text'],
            ['key' => 'is_active', 'label' => 'Status', 'type' => 'select', 'source' => [1 => 'Aktif', 0 => 'Nonaktif']],
        ];
    }

    public function actions(): array
    {
        return ['create' => true, 'update' => true, 'delete' => true, 'export' => false, 'import' => false];
    }

    public function customActions(): array
    {
        return [];
    }
}
