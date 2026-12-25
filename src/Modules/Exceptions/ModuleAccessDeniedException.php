<?php

namespace CoreBank\Master\Modules\Exceptions;

use RuntimeException;

final class ModuleAccessDeniedException extends RuntimeException implements RendersUserFacingError
{
    public static function forReason(string $moduleKey, string $reason): self
    {
        return new self("Access to module [{$moduleKey}] denied: {$reason}.");
    }

    public function userTitle(): string
    {
        return 'Akses Ditolak';
    }

    public function userMessage(): string
    {
        return 'Anda tidak memiliki izin untuk mengakses modul ini. Hubungi admin bank Anda jika menurut Anda ini keliru.';
    }

    public function httpStatus(): int
    {
        return 403;
    }
}
