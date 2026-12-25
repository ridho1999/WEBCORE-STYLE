<?php

namespace CoreBank\Master\Modules\Exceptions;

use RuntimeException;

final class ActionNotEnabledException extends RuntimeException implements RendersUserFacingError
{
    public static function forAction(string $action, string $moduleKey): self
    {
        return new self("Action [{$action}] is not enabled for module [{$moduleKey}].");
    }

    public function userTitle(): string
    {
        return 'Aksi Tidak Diizinkan';
    }

    public function userMessage(): string
    {
        return 'Aksi ini belum diaktifkan untuk modul ini. Hubungi admin bank Anda jika Anda membutuhkan akses ini.';
    }

    public function httpStatus(): int
    {
        return 403;
    }
}
