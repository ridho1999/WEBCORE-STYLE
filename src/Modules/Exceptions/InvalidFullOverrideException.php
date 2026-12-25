<?php

namespace CoreBank\Master\Modules\Exceptions;

use RuntimeException;

final class InvalidFullOverrideException extends RuntimeException implements RendersUserFacingError
{
    public static function forClass(string $moduleKey, string $class): self
    {
        return new self("Full override class [{$class}] for module [{$moduleKey}] does not implement ModuleContract.");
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
