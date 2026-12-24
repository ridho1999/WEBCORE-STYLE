<?php

namespace CoreBank\Master\Modules\Base;

use CoreBank\Master\Modules\Base\Models\Device;
use CoreBank\Master\Modules\Base\Models\DeviceBrand;
use CoreBank\Master\Modules\Contracts\ModuleContract;
use CoreBank\Master\Services\CrudActionService;
use Illuminate\Database\Eloquent\Builder;

/**
 * Modul bisnis kedua MASTER (lihat docs/superpowers/specs/2026-12-24-master-
 * second-business-module-design.md) — membuktikan ModuleContract generik di
 * luar MerchantModule: baseQuery() dengan join lintas-modul (ke Merchant yang
 * sudah ada), satu filter select, dan satu custom action nyata.
 */
class DeviceModule implements ModuleContract
{
    public function key(): string
    {
        return 'device';
    }

    public function columns(): array
    {
        return [
            ['key' => 'serial_number', 'label' => 'Serial Number', 'order' => 1, 'format' => null, 'source' => null],
            ['key' => 'imei', 'label' => 'IMEI', 'order' => 2, 'format' => null, 'source' => null],
            ['key' => 'brand_name', 'label' => 'Brand', 'order' => 3, 'format' => null, 'source' => null],
            ['key' => 'model', 'label' => 'Model', 'order' => 4, 'format' => null, 'source' => null],
            ['key' => 'terminal_id', 'label' => 'Terminal ID', 'order' => 5, 'format' => null, 'source' => null],
            ['key' => 'merchant_mid', 'label' => 'Merchant MID', 'order' => 6, 'format' => null, 'source' => null],
            ['key' => 'merchant_name', 'label' => 'Merchant', 'order' => 7, 'format' => null, 'source' => null],
        ];
    }

    public function baseQuery(): Builder
    {
        return Device::query()->with(['brand', 'merchant']);
    }

    public function slots(): array
    {
        return [
            'header_actions' => [],
            'extra_columns' => [],
            'extra_filters' => [],
        ];
    }

    public function formFields(): array
    {
        return [
            [
                'key' => 'serial_number',
                'label' => 'Serial Number',
                'type' => 'text',
                'order' => 1,
                'rules' => ['required', 'string', 'max:255', 'unique:devices,serial_number'],
            ],
            [
                'key' => 'imei',
                'label' => 'IMEI',
                'type' => 'text',
                'order' => 2,
                'rules' => ['required', 'string', 'max:255', 'unique:devices,imei'],
            ],
            // Nullable (ruling, plan 2026-12-24 Task 5): brand hanya metadata,
            // bukan field identitas wajib — device tetap valid tanpa brand
            // tercatat (lihat Device::getBrandNameAttribute() yang sudah
            // default ke '-' saat belum ada brand).
            [
                'key' => 'device_brand_id',
                'label' => 'Brand',
                'type' => 'select',
                'order' => 3,
                'source' => fn () => DeviceBrand::query()->pluck('name', 'id')->all(),
                'rules' => ['nullable', 'exists:device_brands,id'],
            ],
            [
                'key' => 'model',
                'label' => 'Model',
                'type' => 'text',
                'order' => 4,
                'rules' => ['nullable', 'string', 'max:255'],
            ],
            [
                'key' => 'terminal_id',
                'label' => 'Terminal ID',
                'type' => 'text',
                'order' => 5,
                'rules' => ['nullable', 'string', 'max:255'],
            ],
            // Sengaja ADA di form (bisa diedit manual) walau juga diubah lewat
            // customActions()['unlink_device'] di bawah — lihat Keputusan
            // Desain di spec: CrudActionService::validatedAttributes() hanya
            // mengizinkan key yang ada di formFields(), jadi mengecualikan
            // field ini dari form akan membuat custom action gagal menulis
            // lewat CrudActionService sama sekali. Tanpa unique/exists rule —
            // longgar sama seperti join device.mid = merchant.mid di project
            // lama, yang juga bukan FK sungguhan.
            [
                'key' => 'merchant_mid',
                'label' => 'Merchant MID',
                'type' => 'text',
                'order' => 6,
                'rules' => ['nullable', 'string', 'max:255'],
            ],
        ];
    }

    public function filters(): array
    {
        return [
            [
                'key' => 'device_brand_id',
                'label' => 'Brand',
                'type' => 'select',
                'source' => fn () => DeviceBrand::query()->pluck('name', 'id')->all(),
            ],
        ];
    }

    public function actions(): array
    {
        return [
            'create' => true,
            'update' => true,
            'delete' => true,
            // Sengaja false — plan ini tidak menyambungkan tombol export/import
            // ke UI mana pun (lihat Global Constraints di plan); true akan
            // menjanjikan kapabilitas yang tidak benar-benar ada.
            'export' => false,
            'import' => false,
        ];
    }

    public function customActions(): array
    {
        return [
            'unlink_device' => [
                'label' => 'Unlink Device',
                'permission' => 'device.unlink_device',
                // Sama persis gaya MerchantModule::customActions()['reset_status']:
                // lewat CrudActionService supaya tetap satu-satunya jalur tulis
                // yang sah. Tidak ada guard "sudah null?" — idempoten dengan
                // sengaja, sama seperti reset_status tidak memeriksa status
                // sebelumnya.
                'handler' => function (int|string $id, string $bankCode, string $role): void {
                    app(CrudActionService::class)->update($this, $id, ['merchant_mid' => null], $bankCode, $role);
                },
            ],
        ];
    }
}
