<?php

namespace CoreBank\Master\Http\Middleware;

use Illuminate\Http\Middleware\TrustProxies as Middleware;

/**
 * $proxies pulled from config('master.trusted_proxies', []) at request time
 * (not a class property default, which can't call config() at class-load
 * time). Default empty array => no proxy trusted => X-Forwarded-For is
 * ignored entirely and request()->ip() stays the real connecting peer,
 * un-spoofable via headers, until a bank deployment fills this config in.
 */
class TrustProxies extends Middleware
{
    protected function proxies(): array
    {
        return config('master.trusted_proxies', []);
    }
}
