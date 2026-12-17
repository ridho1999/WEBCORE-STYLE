<?php

namespace CoreBank\Master\Tests\Http\Middleware;

use CoreBank\Master\Http\Middleware\TrustProxies;
use CoreBank\Master\Tests\TestCase;
use Illuminate\Auth\Events\Login;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TrustProxiesTest extends TestCase
{
    private function fakeUser(int|string $id): Authenticatable
    {
        return new class($id) implements Authenticatable
        {
            public function __construct(private int|string $id) {}

            public function getAuthIdentifierName()
            {
                return 'id';
            }

            public function getAuthIdentifier()
            {
                return $this->id;
            }

            public function getAuthPasswordName()
            {
                return 'password';
            }

            public function getAuthPassword()
            {
                return 'hashed';
            }

            public function getRememberToken()
            {
                return null;
            }

            public function setRememberToken($value) {}

            public function getRememberTokenName()
            {
                return 'remember_token';
            }
        };
    }

    private function requestFromProxy(): Request
    {
        return Request::create('/modules/merchant', 'GET', [], [], [], [
            'REMOTE_ADDR' => '10.0.0.1',
            'HTTP_X_FORWARDED_FOR' => '203.0.113.5',
        ]);
    }

    public function test_forwarded_ip_ignored_when_no_trusted_proxies_configured(): void
    {
        $request = $this->requestFromProxy();

        (new TrustProxies())->handle($request, fn ($req) => $req);

        $this->assertSame('10.0.0.1', $request->ip());
    }

    public function test_forwarded_ip_used_when_peer_is_a_trusted_proxy(): void
    {
        config(['master.trusted_proxies' => ['10.0.0.1']]);

        $request = $this->requestFromProxy();

        (new TrustProxies())->handle($request, fn ($req) => $req);

        $this->assertSame('203.0.113.5', $request->ip());
    }

    public function test_login_audit_records_real_client_ip_behind_trusted_proxy(): void
    {
        config(['master.trusted_proxies' => ['10.0.0.1']]);

        $request = $this->requestFromProxy();
        (new TrustProxies())->handle($request, fn ($req) => $req);

        $this->app->instance('request', $request);

        event(new Login('web', $this->fakeUser(5), false));

        $row = DB::table('audit_logs')->where('action', 'login')->first();
        $after = json_decode($row->after, true);

        $this->assertSame('203.0.113.5', $after['ip']);
    }
}
