<?php

namespace CoreBank\Master\Modules\Base;

use CoreBank\Master\Modules\Base\Models\InstansiReceiver;
use CoreBank\Master\Modules\Base\Models\Kota;
use CoreBank\Master\Modules\Contracts\ModuleContract;
use Illuminate\Database\Eloquent\Builder;

/**
 * Padanan bersih dari InstansiReceiverRef/reff_instansi_receiver di project
 * lama — katalog instansi penerima dana (mis. untuk setoran/retribusi),
 * dengan info rekening tujuan opsional.
 *
 * `group`/`kota_id` (retrofit subsistem rekonsiliasi dana Samsat,
 * 2026-12-25): mengklasifikasikan baris sebagai provinsi/jasaraharja/polda/
 * kabkota, dipakai SamsatFundRemittanceService/SamsatSlipDepositService.
 * `kota_id` cuma relevan untuk grup kabkota -- UI tidak memvalidasi
 * kombinasi ini (bank admin yang mengisi referensi, bukan transaksi).
 */
class InstansiReceiverModule implements ModuleContract
{
    public function key(): string
    {
        return 'instansi_receiver';
    }

    public function columns(): array
    {
        return [
            ['key' => 'instansi_receiver_name', 'label' => 'Nama Instansi', 'order' => 1, 'format' => null, 'source' => null],
            ['key' => 'account_receiver', 'label' => 'Nama Rekening', 'order' => 2, 'format' => null, 'source' => null],
            ['key' => 'account_no', 'label' => 'No. Rekening', 'order' => 3, 'format' => null, 'source' => null],
            ['key' => 'group', 'label' => 'Grup', 'order' => 4, 'format' => null, 'source' => null],
            ['key' => 'kota_name', 'label' => 'Kab/Kota', 'order' => 5, 'format' => null, 'source' => null],
            ['key' => 'created_at', 'label' => 'Dibuat', 'order' => 6, 'format' => 'datetime', 'source' => null],
        ];
    }

    public function baseQuery(): Builder
    {
        return InstansiReceiver::query();
    }

    public function slots(): array
    {
        return ['header_actions' => [], 'extra_columns' => [], 'extra_filters' => []];
    }

    public function formFields(): array
    {
        return [
            ['key' => 'instansi_receiver_name', 'label' => 'Nama Instansi', 'type' => 'text', 'order' => 1, 'rules' => ['required', 'string', 'max:255', 'unique:reff_instansi_receiver,instansi_receiver_name']],
            ['key' => 'account_receiver', 'label' => 'Nama Rekening', 'type' => 'text', 'order' => 2, 'rules' => ['nullable', 'string', 'max:255']],
            ['key' => 'account_no', 'label' => 'No. Rekening', 'type' => 'text', 'order' => 3, 'rules' => ['nullable', 'string', 'max:50']],
            [
                'key' => 'group', 'label' => 'Grup', 'type' => 'select', 'order' => 4,
                'source' => [
                    'provinsi' => 'Bapenda Provinsi',
                    'jasaraharja' => 'PT Jasa Raharja',
                    'polda' => 'Polda',
                    'kabkota' => 'Bapenda Kab/Kota',
                ],
                'rules' => ['nullable', 'in:provinsi,jasaraharja,polda,kabkota'],
            ],
            [
                'key' => 'kota_id', 'label' => 'Kab/Kota (khusus grup Bapenda Kab/Kota)', 'type' => 'select', 'order' => 5,
                'source' => fn () => Kota::query()->pluck('name_kota', 'id')->all(),
                'rules' => ['nullable', 'exists:reff_kota,id'],
            ],
        ];
    }

    public function filters(): array
    {
        return [
            ['key' => 'instansi_receiver_name', 'label' => 'Nama Instansi', 'type' => 'text'],
            [
                'key' => 'group', 'label' => 'Grup', 'type' => 'select',
                'source' => [
                    'provinsi' => 'Bapenda Provinsi',
                    'jasaraharja' => 'PT Jasa Raharja',
                    'polda' => 'Polda',
                    'kabkota' => 'Bapenda Kab/Kota',
                ],
            ],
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
