<?php

namespace CoreBank\Master\Http\Middleware;

use Closure;
use CoreBank\Master\Core\BankConfig;
use CoreBank\Master\Services\AuditService;
use CoreBank\Master\Services\MenuPermissionService;
use CoreBank\Master\Support\AuthRole;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CheckModulePermission
{
    public function __construct(
        private readonly MenuPermissionService $permissions,
    ) {}

    public function handle(Request $request, Closure $next, string $moduleKey): Response
    {
        $bankCode = app(BankConfig::class)->code();
        $role = AuthRole::resolve(auth()->user()?->role);

        if (! $role || ! $this->permissions->canAccess($bankCode, $role, $moduleKey)) {
            app(AuditService::class)->record(
                'access_denied',
                'module',
                $moduleKey,
                [],
                ['reason' => 'permission_denied', 'bank_code' => $bankCode, 'role' => $role],
                auth()->id() !== null ? (string) auth()->id() : null,
            );

            abort(403);
        }

        return $next($request);
    }
}
