<?php

namespace CoreBank\Master\Tests\Core;

use CoreBank\Master\Modules\Exceptions\ActionNotEnabledException;
use CoreBank\Master\Modules\Exceptions\CustomActionNotAllowedException;
use CoreBank\Master\Modules\Exceptions\CustomActionNotFoundException;
use CoreBank\Master\Modules\Exceptions\InvalidFullOverrideException;
use CoreBank\Master\Modules\Exceptions\ModuleAccessDeniedException;
use CoreBank\Master\Modules\Exceptions\ModuleNotFoundException;
use CoreBank\Master\Modules\Fields\Exceptions\UnknownFieldTypeException;
use CoreBank\Master\Modules\Filters\Exceptions\UnknownFilterTypeException;
use CoreBank\Master\Tests\TestCase;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Http\Request;

/**
 * Before this, all 9 domain exceptions were plain RuntimeExceptions with raw
 * English developer-facing messages ("Access to module [x] denied: reason.")
 * — when uncaught (e.g. ModuleAccessDeniedException thrown from a Livewire
 * AJAX update request after ensureAccessible() re-checks and finds access
 * was revoked mid-session), that raw string is exactly what an end-user
 * (a bank teller/staff) would see. These tests exercise the real registered
 * ExceptionHandler (MasterServiceProvider::boot()'s renderable() mapping),
 * not a hand-rolled stand-in, so a change to the real wiring is what makes
 * them fail.
 *
 * ModuleValidationException is deliberately NOT covered here: it is already
 * caught locally in ModuleForm::save() and converted into field-level
 * Livewire validation errors (shown inline via @error() in the form), so it
 * never reaches this global handler in normal operation.
 */
class UserFacingExceptionRenderingTest extends TestCase
{
    private function render(\Throwable $e): \Illuminate\Http\Response|\Symfony\Component\HttpFoundation\Response
    {
        return app(ExceptionHandler::class)->render(Request::create('/modules/merchant'), $e);
    }

    public function test_module_access_denied_renders_as_friendly_403(): void
    {
        $e = ModuleAccessDeniedException::forReason('merchant', 'permission_denied');

        $response = $this->render($e);

        $this->assertSame(403, $response->getStatusCode());
        $this->assertStringContainsString('Akses Ditolak', $response->getContent());
        $this->assertStringNotContainsString('permission_denied', $response->getContent());
    }

    public function test_action_not_enabled_renders_as_friendly_403(): void
    {
        $e = ActionNotEnabledException::forAction('export', 'merchant');

        $response = $this->render($e);

        $this->assertSame(403, $response->getStatusCode());
        $this->assertStringContainsString('Aksi Tidak Diizinkan', $response->getContent());
        $this->assertStringNotContainsString('is not enabled for module', $response->getContent());
    }

    public function test_custom_action_not_allowed_renders_as_friendly_403(): void
    {
        $e = CustomActionNotAllowedException::forAction('reset_status', 'merchant');

        $response = $this->render($e);

        $this->assertSame(403, $response->getStatusCode());
        $this->assertStringContainsString('Aksi Tidak Diizinkan', $response->getContent());
        $this->assertStringNotContainsString('is not allowed for module', $response->getContent());
    }

    public function test_custom_action_not_found_renders_as_friendly_404(): void
    {
        $e = CustomActionNotFoundException::forKey('reset_status', 'merchant');

        $response = $this->render($e);

        $this->assertSame(404, $response->getStatusCode());
        $this->assertStringContainsString('Aksi Tidak Ditemukan', $response->getContent());
        $this->assertStringNotContainsString('is not defined for module', $response->getContent());
    }

    public function test_module_not_found_renders_as_friendly_404(): void
    {
        $e = ModuleNotFoundException::forKey('tidak_ada');

        $response = $this->render($e);

        $this->assertSame(404, $response->getStatusCode());
        $this->assertStringContainsString('Modul Tidak Ditemukan', $response->getContent());
        $this->assertStringNotContainsString('is not registered', $response->getContent());
    }

    public function test_invalid_full_override_renders_as_friendly_500(): void
    {
        $e = InvalidFullOverrideException::forClass('merchant', 'Not\\A\\Module');

        $response = $this->render($e);

        // Laravel's own default 500 (app.debug=false in tests) is a bare
        // generic "Server Error" page with no useful text either — so
        // "doesn't contain the raw string" alone would pass by accident
        // even with no fix at all. Asserting the friendly title is what
        // actually proves our renderable() ran instead of Laravel's default.
        $this->assertSame(500, $response->getStatusCode());
        $this->assertStringContainsString('Kesalahan Konfigurasi', $response->getContent());
        $this->assertStringNotContainsString('does not implement ModuleContract', $response->getContent());
    }

    public function test_unknown_field_type_renders_as_friendly_500(): void
    {
        $e = UnknownFieldTypeException::forType('bogus_type');

        $response = $this->render($e);

        $this->assertSame(500, $response->getStatusCode());
        $this->assertStringContainsString('Kesalahan Konfigurasi', $response->getContent());
        $this->assertStringNotContainsString('is not registered', $response->getContent());
    }

    public function test_unknown_filter_type_renders_as_friendly_500(): void
    {
        $e = UnknownFilterTypeException::forType('bogus_type');

        $response = $this->render($e);

        $this->assertSame(500, $response->getStatusCode());
        $this->assertStringContainsString('Kesalahan Konfigurasi', $response->getContent());
        $this->assertStringNotContainsString('is not registered', $response->getContent());
    }

    public function test_an_unrelated_exception_is_left_to_laravels_default_handling(): void
    {
        $response = $this->render(new \RuntimeException('some unrelated internal error'));

        // Not intercepted by our renderable(): Laravel's own default
        // handling applies (500 in production config, a debug page in
        // testbench's default debug-on config) — the point of this test
        // is only that our renderable() returns null for it rather than
        // swallowing every Throwable in the application.
        $this->assertSame(500, $response->getStatusCode());
    }
}
