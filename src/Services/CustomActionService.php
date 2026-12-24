<?php

namespace CoreBank\Master\Services;

use CoreBank\Master\Modules\Contracts\ModuleContract;
use CoreBank\Master\Modules\Exceptions\CustomActionNotAllowedException;
use CoreBank\Master\Modules\Exceptions\CustomActionNotFoundException;

class CustomActionService
{
    /**
     * Jalur permission-check + audit ini SAMA untuk setiap aksi custom di
     * modul mana pun — tidak ditulis ulang per aksi. Handler aksi (lewat
     * CrudActionService, lihat MerchantModule::customActions()) melakukan
     * pengecekan izin modul dasarnya SENDIRI — run() di sini HANYA mengecek
     * izin aksi custom itu sendiri (definition['permission']), bukan
     * pengganti pengecekan izin modul dasar.
     */
    /**
     * $payload: nilai tambahan di luar id/bankCode/role yang dibutuhkan
     * sebagian handler (mis. UserModule::customActions()['reset_password']
     * butuh password baru) — default array kosong supaya handler lama yang
     * closure-nya cuma 3 parameter (reset_status, unlink_device) tetap jalan
     * tanpa perubahan apa pun; PHP mengabaikan argumen ekstra yang dikirim
     * ke closure dengan parameter lebih sedikit.
     */
    public function run(ModuleContract $module, string $actionKey, int|string $entityId, string $bankCode, string $role, array $payload = []): mixed
    {
        $definitions = $module->customActions();

        if (! array_key_exists($actionKey, $definitions)) {
            throw CustomActionNotFoundException::forKey($actionKey, $module->key());
        }

        $definition = $definitions[$actionKey];

        if (! app(MenuPermissionService::class)->canAccess($bankCode, $role, $definition['permission'])) {
            throw CustomActionNotAllowedException::forAction($actionKey, $module->key());
        }

        $result = $definition['handler']($entityId, $bankCode, $role, $payload);

        app(AuditService::class)->record(
            'custom:'.$actionKey,
            $module->key(),
            $entityId,
            [],
            [],
            auth()->id() !== null ? (string) auth()->id() : null,
        );

        return $result;
    }
}
