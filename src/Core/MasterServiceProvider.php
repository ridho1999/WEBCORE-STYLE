<?php

namespace CoreBank\Master\Core;

use CoreBank\Master\Http\Middleware\CheckModuleFeatureGate;
use CoreBank\Master\Http\Middleware\CheckModulePermission;
use CoreBank\Master\Http\Middleware\TrustProxies;
use CoreBank\Master\Modules\Base\MerchantModule;
use CoreBank\Master\Modules\Registry;
use CoreBank\Master\Modules\Support\OverrideLocator;
use CoreBank\Master\Services\AuditService;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Support\ServiceProvider;

class MasterServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(Registry::class, function () {
            $registry = new Registry();
            $registry->register('merchant', MerchantModule::class);

            return $registry;
        });

        // Dipindah lebih awal dari rencana semula di Task 12 (lihat Task 8 Interfaces):
        // OverrideLocator butuh BankConfig::overridesPath() dan adalah konsumen PERTAMA
        // yang benar-benar memerlukan BankConfig lewat container.
        $this->app->singleton(BankConfig::class, fn ($app) => BankConfig::load(config('master.bank_config_path')));

        $this->app->singleton(
            OverrideLocator::class,
            fn ($app) => new OverrideLocator($app->make(BankConfig::class)->overridesPath())
        );
    }

    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__.'/../../resources/views', 'master');

        // Retrofit (Task 9): sebelum ini TIDAK ADA tempat manapun yang mendaftarkan
        // database/migrations/ ke Laravel/Testbench — migration yang sudah dibuat
        // (Task 4, task ini) hanya file di disk, tidak pernah benar-benar dieksekusi.
        $this->loadMigrationsFrom(__DIR__.'/../../database/migrations');

        $this->app['router']->aliasMiddleware('module.feature', CheckModuleFeatureGate::class);
        $this->app['router']->aliasMiddleware('module.permission', CheckModulePermission::class);

        // Retrofit (Task 10): jejak login/logout/gagal login ditulis lewat closure
        // event bawaan Laravel langsung ke AuditService — satu tabel audit_logs yang
        // sama, bukan infrastruktur baru.
        $this->app['events']->listen(Login::class, function (Login $event) {
            $this->app->make(AuditService::class)->record(
                'login',
                'auth',
                $event->user->getAuthIdentifier(),
                [],
                ['ip' => request()->ip()],
                (string) $event->user->getAuthIdentifier(),
            );
        });

        $this->app['events']->listen(Logout::class, function (Logout $event) {
            $this->app->make(AuditService::class)->record(
                'logout',
                'auth',
                $event->user?->getAuthIdentifier() ?? 'unknown',
                ['ip' => request()->ip()],
                [],
                $event->user ? (string) $event->user->getAuthIdentifier() : null,
            );
        });

        $this->app['events']->listen(Failed::class, function (Failed $event) {
            // PENTING: hanya ambil key 'email' dari $event->credentials — JANGAN
            // PERNAH serialize seluruh array itu, karena berisi password mentah
            // yang dicoba. Identifier (email) sengaja TIDAK dimasker di sini
            // (beda dengan sensitiveKeys() Task 11) karena baris ini dipakai tim
            // keamanan bank untuk investigasi percobaan brute-force.
            $this->app->make(AuditService::class)->record(
                'login_failed',
                'auth',
                $event->credentials['email'] ?? 'unknown',
                [],
                ['ip' => request()->ip(), 'identifier' => $event->credentials['email'] ?? null],
                null,
            );
        });

        // Package mendaftarkan sendiri middleware-nya ke stack global lewat
        // pushMiddleware() bawaan Laravel — aplikasi bank tidak perlu mengedit
        // Kernel-nya sendiri, cukup mengisi config master.trusted_proxies kalau
        // memang ada reverse proxy di depannya.
        $this->app[Kernel::class]->pushMiddleware(TrustProxies::class);
    }
}
