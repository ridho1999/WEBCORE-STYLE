<?php

namespace CoreBank\Master\Http\Middleware;

use Closure;
use CoreBank\Master\Core\BankConfig;
use CoreBank\Master\Services\AuditService;
use CoreBank\Master\Services\SessionGuardService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnforceSingleSession
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! auth()->check()) {
            return $next($request);
        }

        $bankCode = app(BankConfig::class)->code();
        $userId = auth()->id();
        $token = $request->session()->get('master.active_session_token');

        if (! app(SessionGuardService::class)->isCurrent($bankCode, $userId, $token)) {
            app(AuditService::class)->record(
                'session_kicked',
                'auth',
                $userId,
                [],
                ['bank_code' => $bankCode, 'reason' => 'superseded_by_newer_login'],
                (string) $userId,
            );

            Auth::guard()->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            abort(419, 'Sesi Anda telah berakhir karena akun ini login di sesi/perangkat lain.');
        }

        return $next($request);
    }
}
