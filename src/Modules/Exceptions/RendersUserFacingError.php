<?php

namespace CoreBank\Master\Modules\Exceptions;

/**
 * Implemented by every domain exception that can reach an end user (a bank
 * teller/staff) rather than only a developer/log — see
 * MasterServiceProvider::boot()'s single renderable() registration, which
 * renders ANY Throwable implementing this interface as the shared
 * master::errors.module-error view instead of leaking getMessage()'s raw,
 * English, technical string (e.g. "Access to module [x] denied: reason.").
 *
 * getMessage() itself is deliberately left untouched on every implementing
 * class — it still carries the precise technical detail for logs
 * (CrashReporterContract::report(), AuditService) and for existing tests
 * that assert on it. userTitle()/userMessage() are additive.
 *
 * ModuleValidationException does NOT implement this: it is already caught
 * locally in ModuleForm::save() and converted into field-level Livewire
 * validation errors, so it never reaches this global handler in normal
 * operation.
 */
interface RendersUserFacingError
{
    public function userTitle(): string;

    public function userMessage(): string;

    public function httpStatus(): int;
}
