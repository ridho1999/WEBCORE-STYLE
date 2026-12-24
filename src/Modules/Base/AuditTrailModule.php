<?php

namespace CoreBank\Master\Modules\Base;

use CoreBank\Master\Modules\Base\Models\AuditLog;
use CoreBank\Master\Modules\Contracts\ModuleContract;
use Illuminate\Database\Eloquent\Builder;

/**
 * Padanan dari AuditTrailConfig di project lama — tapi read-only murni
 * (actions() semua false, formFields() kosong: tidak ada create/update/
 * delete lewat modul ini) dan membaca audit_logs milik sistem baru
 * sendiri, bukan audits/users_admin/groups_admin lama (lihat AuditLog
 * model). Satu dari 6 kelas "Config" lama; AuditTrailEdcConfig,
 * BillerFormFieldConfig, BillerFormSchemaConfig, dan MenuManagementConfig
 * sengaja belum dibangun (lihat laporan ke user).
 */
class AuditTrailModule implements ModuleContract
{
    public function key(): string
    {
        return 'audit_trail';
    }

    public function columns(): array
    {
        return [
            ['key' => 'actor_name', 'label' => 'Pengguna', 'order' => 1, 'format' => null, 'source' => null],
            ['key' => 'action', 'label' => 'Aksi', 'order' => 2, 'format' => null, 'source' => null],
            ['key' => 'entity_type', 'label' => 'Tipe Data', 'order' => 3, 'format' => null, 'source' => null],
            ['key' => 'entity_id', 'label' => 'ID Data', 'order' => 4, 'format' => null, 'source' => null],
            ['key' => 'before', 'label' => 'Sebelum', 'order' => 5, 'format' => null, 'source' => null],
            ['key' => 'after', 'label' => 'Sesudah', 'order' => 6, 'format' => null, 'source' => null],
            ['key' => 'created_at', 'label' => 'Tanggal', 'order' => 7, 'format' => 'datetime', 'source' => null],
        ];
    }

    public function baseQuery(): Builder
    {
        return AuditLog::query()->orderByDesc('created_at');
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
            ['key' => 'entity_type', 'label' => 'Tipe Data', 'type' => 'text'],
            ['key' => 'actor', 'label' => 'Pengguna (ID/username)', 'type' => 'text'],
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
