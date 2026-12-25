<?php

namespace CoreBank\Master\Modules\Exceptions;

use RuntimeException;

final class CustomActionNotAllowedException extends RuntimeException implements RendersUserFacingError
{
    public static function forAction(string $actionKey, string $moduleKey): self
    {
        return new self("Custom action [{$actionKey}] is not allowed for module [{$moduleKey}].");
    }

    public function userTitle(): string
    {
        return 'Aksi Tidak Diizinkan';
    }

    public function userMessage(): string
    {
        return 'Aksi khusus ini tidak diizinkan untuk modul ini. Hubungi admin bank Anda jika Anda membutuhkan akses ini.';
    }

    public function httpStatus(): int
    {
        return 403;
    }
}
