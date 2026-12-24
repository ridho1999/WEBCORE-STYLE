<?php

namespace CoreBank\Master\Http\Middleware;

use Closure;
use CoreBank\Master\Modules\FeatureGate;
use CoreBank\Master\Services\AuditService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sama tujuannya dengan CheckModuleFeatureGate, tapi TANPA mensyaratkan
 * $moduleKey terdaftar di Registry (lihat Registry::isAccessible(), yang
 * memanggil has() dulu sebelum gate->isActive()). CheckModuleFeatureGate
 * hanya cocok untuk ModuleContract tabel-datar; fitur seperti dashboard
 * Samsat (data pivot/ledger, bukan ModuleContract) butuh feature flag yang
 * sama tanpa ikut terseret ke mekanisme Registry/kolom/query override yang
 * tidak relevan untuknya.
 */
class CheckFeatureFlag
{
    public function __construct(
        private readonly FeatureGate $gate,
    ) {}

    public function handle(Request $request, Closure $next, string $moduleKey): Response
    {
        if (! $this->gate->isActive($moduleKey)) {
            app(AuditService::class)->record(
                'access_denied',
                'module',
                $moduleKey,
                [],
                ['reason' => 'feature_inactive'],
                auth()->id() !== null ? (string) auth()->id() : null,
            );

            abort(403);
        }

        return $next($request);
    }
}
