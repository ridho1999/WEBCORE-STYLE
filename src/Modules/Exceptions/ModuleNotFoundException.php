<?php

namespace CoreBank\Master\Modules\Exceptions;

use RuntimeException;

final class ModuleNotFoundException extends RuntimeException implements RendersUserFacingError
{
    public static function forKey(string $key): self
    {
        return new self("Module [{$key}] is not registered.");
    }

    public function userTitle(): string
    {
        return 'Modul Tidak Ditemukan';
    }

    public function userMessage(): string
    {
        return 'Modul yang Anda tuju tidak terdaftar atau belum tersedia.';
    }

    public function httpStatus(): int
    {
        return 404;
    }
}
