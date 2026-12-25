<?php

namespace CoreBank\Master\Modules\Filters\Exceptions;

use CoreBank\Master\Modules\Exceptions\RendersUserFacingError;
use RuntimeException;

final class UnknownFilterTypeException extends RuntimeException implements RendersUserFacingError
{
    public static function forType(string $type): self
    {
        return new self("Filter type [{$type}] is not registered.");
    }

    public function userTitle(): string
    {
        return 'Kesalahan Konfigurasi';
    }

    public function userMessage(): string
    {
        return 'Terjadi kesalahan konfigurasi pada modul ini. Hubungi tim teknis bank Anda.';
    }

    public function httpStatus(): int
    {
        return 500;
    }
}
