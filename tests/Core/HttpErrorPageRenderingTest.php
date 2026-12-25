<?php

namespace CoreBank\Master\Tests\Core;

use CoreBank\Master\Services\SessionGuardService;
use CoreBank\Master\Tests\TestCase;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Http\Request;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Covers the generic Laravel/Symfony HTTP exceptions (403/404/419/422/429/
 * 500/503) a user can hit on one of webcore-style's OWN routes — e.g. the
 * CheckModulePermission middleware's abort(403), or a mistyped module key
 * hitting the 404 the router itself raises before any of our own domain
 * exceptions get a chance to run.
 *
 * Deliberately scoped to routes whose name starts with "master." (this
 * package's own naming convention — see master.modules.*, master.samsat.*,
 * master.assets.css) rather than applied globally: webcore-style is a
 * package mounted inside a larger host application, and hijacking the HOST
 * app's own 404/500/etc. pages for routes that have nothing to do with this
 * package would be overreach a package has no business doing, and would
 * make debugging the host's own unrelated pages harder, not easier. A 403/
 * 404/etc. on a route the host app owns must keep going through the host's
 * own (or Laravel's default) error handling untouched.
 */
class HttpErrorPageRenderingTest extends TestCase
{
    private function requestForRoute(?string $routeName): Request
    {
        $request = Request::create('/modules/merchant');

        if ($routeName !== null) {
            $route = new RoutingRoute(['GET'], '/modules/merchant', []);
            $route->name($routeName);
            $request->setRouteResolver(fn () => $route);
        }

        return $request;
    }

    private function render(\Throwable $e, ?string $routeName): \Illuminate\Http\Response|\Symfony\Component\HttpFoundation\Response
    {
        return app(ExceptionHandler::class)->render($this->requestForRoute($routeName), $e);
    }

    public function test_404_on_a_master_route_renders_as_friendly_indonesian_page(): void
    {
        $response = $this->render(new NotFoundHttpException(), 'master.modules.merchant');

        $this->assertSame(404, $response->getStatusCode());
        $this->assertStringContainsString('Halaman Tidak Ditemukan', $response->getContent());
    }

    public function test_403_on_a_master_route_renders_as_friendly_indonesian_page(): void
    {
        $response = $this->render(new HttpException(403), 'master.modules.merchant');

        $this->assertSame(403, $response->getStatusCode());
        $this->assertStringContainsString('Akses Ditolak', $response->getContent());
    }

    public function test_419_on_a_master_route_renders_as_friendly_indonesian_page(): void
    {
        $response = $this->render(new HttpException(419), 'master.modules.merchant');

        $this->assertSame(419, $response->getStatusCode());
        $this->assertStringContainsString('Sesi Berakhir', $response->getContent());
    }

    public function test_422_on_a_master_route_renders_as_friendly_indonesian_page(): void
    {
        $response = $this->render(new HttpException(422), 'master.modules.merchant');

        $this->assertSame(422, $response->getStatusCode());
        $this->assertStringContainsString('Permintaan Tidak Valid', $response->getContent());
    }

    public function test_429_on_a_master_route_renders_as_friendly_indonesian_page(): void
    {
        $response = $this->render(new HttpException(429), 'master.modules.merchant');

        $this->assertSame(429, $response->getStatusCode());
        $this->assertStringContainsString('Terlalu Banyak Permintaan', $response->getContent());
    }

    public function test_500_on_a_master_route_renders_as_friendly_indonesian_page(): void
    {
        $response = $this->render(new HttpException(500), 'master.modules.merchant');

        $this->assertSame(500, $response->getStatusCode());
        $this->assertStringContainsString('Kesalahan Server', $response->getContent());
    }

    public function test_503_on_a_master_route_renders_as_friendly_indonesian_page(): void
    {
        $response = $this->render(new HttpException(503), 'master.modules.merchant');

        $this->assertSame(503, $response->getStatusCode());
        $this->assertStringContainsString('Sedang Pemeliharaan', $response->getContent());
    }

    public function test_404_on_a_non_master_route_is_left_to_default_handling(): void
    {
        $response = $this->render(new NotFoundHttpException(), 'some.other.host.route');

        $this->assertSame(404, $response->getStatusCode());
        $this->assertStringNotContainsString('Halaman Tidak Ditemukan', $response->getContent());
    }

    public function test_404_with_no_resolved_route_is_left_to_default_handling(): void
    {
        $response = $this->render(new NotFoundHttpException(), null);

        $this->assertSame(404, $response->getStatusCode());
        $this->assertStringNotContainsString('Halaman Tidak Ditemukan', $response->getContent());
    }

    /**
     * End-to-end proof (real route, real middleware stack, no hand-built
     * Request/Exception) that CheckModulePermission's abort(403) — thrown
     * for a feature-active-but-not-permission-allowed module, the most
     * common real way a user hits a 403 on this package's own pages — comes
     * back through the friendly Indonesian page rather than Laravel's bare
     * default 403.
     */
    public function test_real_permission_denied_request_renders_the_friendly_page(): void
    {
        $user = new class(1, 'teller') implements Authenticatable
        {
            public function __construct(public int|string $id, public string $role) {}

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
        $this->actingAs($user);
        app(SessionGuardService::class)->claim('demo', 1);

        // 'merchant' is feature-active but NOT permission-allowed for
        // 'teller' — this is exactly what CheckModulePermission::handle()
        // checks before its abort(403).
        DB::table('tenant_feature_flags')->insert([
            'module_key' => 'merchant',
            'active' => true,
            'activated_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->get('/modules/merchant');

        $response->assertForbidden();
        $response->assertSee('Akses Ditolak');
    }
}
