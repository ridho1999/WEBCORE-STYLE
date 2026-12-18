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
    public function run(ModuleContract $module, string $actionKey, int|string $entityId, string $bankCode, string $role): mixed
    {
        $definitions = $module->customActions();

        if (! array_key_exists($actionKey, $definitions)) {
            throw CustomActionNotFoundException::forKey($actionKey, $module->key());
        }

        $definition = $definitions[$actionKey];

        if (! app(MenuPermissionService::class)->canAccess($bankCode, $role, $definition['permission'])) {
            throw CustomActionNotAllowedException::forAction($actionKey, $module->key());
        }

        $result = $definition['handler']($entityId, $bankCode, $role);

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
