<?php

namespace CoreBank\Master\Tests\Core;

use CoreBank\Master\Tests\TestCase;
use Illuminate\Support\Facades\Route;
use Laravel\SerializableClosure\SerializableClosure;

/**
 * Regresi (temuan reviewer akhir C5): closure route produksi
 * (MasterServiceProvider::boot(), route "master.modules.{key}") sebelum fix
 * ini memanggil `$this->app->make(BankConfig::class)` di dalam tubuhnya,
 * yang secara implisit menangkap `$this` (instance MasterServiceProvider)
 * ke closure. `php artisan route:cache` memanggil
 * Route::prepareForSerialization(), yang membungkus closure action lewat
 * Laravel\SerializableClosure\SerializableClosure::unsigned() lalu
 * men-serialize-nya — proses itu menelusuri setiap variabel yang ditangkap,
 * termasuk $this->app (Container penuh aplikasi), yang pada gilirannya
 * memegang RouteCollection berisi closure route INI SENDIRI: referensi
 * melingkar yang menghasilkan "Maximum call stack size ... Infinite
 * recursion?" nyata (dibuktikan reviewer lewat `php artisan route:cache`
 * sungguhan, dan di sini lewat SerializableClosure::unsigned()+serialize()
 * langsung terhadap closure action route tersebut — jalur yang sama persis
 * yang dipakai route:cache).
 *
 * Fix: closure sekarang memakai helper global app(BankConfig::class)
 * sehingga tidak ada referensi ke $this sama sekali di dalamnya.
 */
class MasterServiceProviderRouteCacheTest extends TestCase
{
    public function test_module_route_closure_survives_route_cache_serialization(): void
    {
        $route = collect(Route::getRoutes()->getRoutes())
            ->first(fn ($r) => $r->getName() === 'master.modules.device');

        $this->assertNotNull($route, 'route master.modules.device not registered');

        $wrapped = SerializableClosure::unsigned($route->getAction('uses'));

        $serialized = serialize($wrapped);

        $this->assertIsString($serialized);
    }
}
