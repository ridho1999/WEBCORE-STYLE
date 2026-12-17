<?php

namespace CoreBank\Master\Http\Middleware;

use Closure;
use CoreBank\Master\Modules\FeatureGate;
use CoreBank\Master\Modules\Registry;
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
            abort(403);
        }

        return $next($request);
    }
}
