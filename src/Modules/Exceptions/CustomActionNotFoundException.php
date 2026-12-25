<?php

namespace CoreBank\Master\Modules\Exceptions;

use RuntimeException;

final class CustomActionNotFoundException extends RuntimeException implements RendersUserFacingError
{
    public static function forKey(string $actionKey, string $moduleKey): self
    {
        return new self("Custom action [{$actionKey}] is not defined for module [{$moduleKey}].");
    }

    public function userTitle(): string
    {
        return 'Aksi Tidak Ditemukan';
    }

    public function userMessage(): string
    {
        return 'Aksi khusus yang diminta tidak terdaftar untuk modul ini.';
    }

    public function httpStatus(): int
    {
        return 404;
    }
}
