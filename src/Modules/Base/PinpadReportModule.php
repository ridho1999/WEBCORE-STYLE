<?php

namespace CoreBank\Master\Modules\Base;

use CoreBank\Master\Modules\Base\Models\PinTransaction;
use CoreBank\Master\Modules\Contracts\ModuleContract;
use Illuminate\Database\Eloquent\Builder;

/**
 * Padanan dari LaporanPinpadReport di project lama — detail transaksi
 * pinpad (pin_transaction), gabungan dengan merchant, device (lewat
 * device.tid = pin_transaction.tid, dipadankan ke devices.terminal_id),
 * service dan status transaksi.
 *
 * Per baris (bukan agregat): `pt.id` langsung dipakai sebagai id
 * CursorPaginator.
 */
class PinpadReportModule implements ModuleContract
{
    public function key(): string
    {
        return 'laporan_pinpad';
    }

    public function columns(): array
    {
        return [
            ['key' => 'transaction_time', 'label' => 'Waktu Transaksi', 'order' => 1, 'format' => 'datetime', 'source' => null],
            ['key' => 'merchant_nm', 'label' => 'Nama Merchant', 'order' => 2, 'format' => null, 'source' => null],
            ['key' => 'mid', 'label' => 'MID', 'order' => 3, 'format' => null, 'source' => null],
            ['key' => 'tid', 'label' => 'TID', 'order' => 4, 'format' => null, 'source' => null],
            ['key' => 'sn', 'label' => 'SN', 'order' => 5, 'format' => null, 'source' => null],
            ['key' => 'card_type', 'label' => 'Jenis Kartu', 'order' => 6, 'format' => null, 'source' => null],
            ['key' => 'card_no', 'label' => 'Nomor Kartu', 'order' => 7, 'format' => null, 'source' => null],
            ['key' => 'service_name', 'label' => 'Aktivitas', 'order' => 8, 'format' => null, 'source' => null],
            ['key' => 'rrn', 'label' => 'RRN', 'order' => 9, 'format' => null, 'source' => null],
            ['key' => 'trace_no', 'label' => 'STAN', 'order' => 10, 'format' => null, 'source' => null],
            ['key' => 'transaction_status_desc', 'label' => 'Status', 'order' => 11, 'format' => null, 'source' => null],
        ];
    }

    public function baseQuery(): Builder
    {
        return PinTransaction::query()
            ->from('pin_transaction as pt')
            ->leftJoin('merchants as merchant', 'pt.mid', '=', 'merchant.mid')
            ->leftJoin('devices as device', 'pt.tid', '=', 'device.terminal_id')
            ->leftJoin('service as s', 'pt.service_id', '=', 's.service_id')
            ->leftJoin('reff_transaction_status as rts', 'pt.transaction_status_id', '=', 'rts.transaction_status_id')
            ->selectRaw("
                pt.id as id,
                pt.transaction_time,
                pt.mid,
                COALESCE(merchant.name, '-') as merchant_nm,
                COALESCE(NULLIF(pt.tid, ''), '-') as tid,
                COALESCE(device.serial_number, '-') as sn,
                COALESCE(pt.card_type, '-') as card_type,
                COALESCE(pt.card_no, '-') as card_no,
                COALESCE(s.service_name, '-') as service_name,
                COALESCE(pt.rrn, '-') as rrn,
                COALESCE(pt.trace_no, '-') as trace_no,
                COALESCE(rts.transaction_status_desc, '-') as transaction_status_desc
            ")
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
        // Catatan: key filter di-qualify dengan alias tabel ("pt."/"s.") karena
        // join ke merchants/service membuat kolom mid/transaction_status_id/
        // service_id ambigu secara SQL kalau tidak di-qualify -- TextFilterApplier
        // memanggil $query->where($key, 'like', ...) tanpa qualifikasi sendiri.
        return [
            ['key' => 'pt.mid', 'label' => 'Merchant', 'type' => 'text'],
            ['key' => 'pt.transaction_status_id', 'label' => 'Status', 'type' => 'text'],
            ['key' => 'pt.service_id', 'label' => 'Aktivitas', 'type' => 'text'],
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
