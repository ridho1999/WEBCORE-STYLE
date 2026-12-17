<?php

namespace CoreBank\Master\Http\Middleware;

use Closure;
use CoreBank\Master\Modules\FeatureGate;
use CoreBank\Master\Modules\Registry;
use CoreBank\Master\Services\AuditService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CheckModuleFeatureGate
{
    public function __construct(
        private readonly Registry $registry,
        private readonly FeatureGate $gate,
    ) {}

    public function handle(Request $request, Closure $next, string $moduleKey): Response
    {
        if (! $this->registry->isAccessible($moduleKey, $this->gate)) {
            // Retrofit (Task 12): catat percobaan akses ditolak SEBELUM abort — AuditService
            // (Task 10) belum ada saat task ini (Task 9) ditulis, jadi baris ini baru
            // ditambahkan sekarang, bukan berarti Task 9 salah urutan.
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
