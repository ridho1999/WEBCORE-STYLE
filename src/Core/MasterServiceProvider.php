<?php

namespace CoreBank\Master\Core;

use CoreBank\Master\Console\Commands\BackupDatabase;
use CoreBank\Master\Console\Commands\BackupRestore;
use CoreBank\Master\Console\Commands\PatchApply;
use CoreBank\Master\Console\Commands\PatchCheck;
use CoreBank\Master\Console\Commands\ReportFeatureStatus;
use CoreBank\Master\Console\Commands\SetFeatureFlag;
use CoreBank\Master\Http\Middleware\CheckModuleFeatureGate;
use CoreBank\Master\Http\Middleware\CheckModulePermission;
use CoreBank\Master\Http\Middleware\EnforceSingleSession;
use CoreBank\Master\Http\Middleware\TrustProxies;
use CoreBank\Master\Modules\Base\MerchantModule;
use CoreBank\Master\Modules\Registry;
use CoreBank\Master\Modules\Support\OverrideLocator;
use CoreBank\Master\Services\AuditService;
use CoreBank\Master\Services\SessionGuardService;
use CoreBank\Master\Support\Backup\ProcessRunnerContract;
use CoreBank\Master\Support\Backup\SymfonyProcessRunner;
use CoreBank\Master\Support\CrashReporter\CrashReporterContract;
use CoreBank\Master\Support\CrashReporter\LogCrashReporter;
use CoreBank\Master\Support\Patch\InstalledMasterVersion;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Console\Scheduling\Schedule;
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

        $this->commands([ReportFeatureStatus::class, SetFeatureFlag::class, BackupDatabase::class, BackupRestore::class, PatchCheck::class, PatchApply::class]);

        $this->app->singleton(CrashReporterContract::class, LogCrashReporter::class);

        $this->app->singleton(ProcessRunnerContract::class, SymfonyProcessRunner::class);
    }

    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__.'/../../resources/views', 'master');

        // Standalone extension point (belum dikonsumsi task manapun di plan ini):
        // hanya isi default channel 'crash' kalau aplikasi bank belum mendefinisikan
        // channel itu sendiri di config/logging.php miliknya — supaya
        // Log::channel('crash') di LogCrashReporter selalu bisa resolve tanpa
        // package ini pernah menimpa konfigurasi logging host yang sudah ada.
        if (config('logging.channels.crash') === null) {
            config(['logging.channels.crash' => [
                'driver' => 'single',
                'path' => storage_path('logs/crash.log'),
                'level' => 'error',
            ]]);
        }

        // Same fill-in-if-unset style as the 'crash' log channel above: host
        // app can override any of these in its own config, otherwise these
        // defaults apply. retention_days is floored to a minimum of 1 at read
        // time in BackupDatabase itself (a host could still set 0 directly).
        if (config('master.backup.path') === null) {
            config(['master.backup.path' => storage_path('app/backups')]);
        }

        if (config('master.backup.mysqldump_path') === null) {
            config(['master.backup.mysqldump_path' => 'mysqldump']);
        }

        if (config('master.backup.mysql_path') === null) {
            config(['master.backup.mysql_path' => 'mysql']);
        }

        if (config('master.backup.retention_days') === null) {
            config(['master.backup.retention_days' => 30]);
        }

        // N6: bounds how long a single restore-time mysql session will wait
        // on a lock held by some other session before failing cleanly,
        // rather than hanging indefinitely (see DatabaseRestoreService).
        if (config('master.backup.lock_wait_timeout') === null) {
            config(['master.backup.lock_wait_timeout' => 5]);
        }

        // Same fill-in-if-unset style as the 'master.backup.*' keys above —
        // production behavior is unchanged (the default IS the design doc's
        // literal installed-package path); tests override it to a temp
        // directory the same way they already override master.backup.path.
        if (config('master.patch.install_path') === null) {
            config(['master.patch.install_path' => base_path('vendor/core-bank/master')]);
        }

        // Same fill-in-if-unset style — where InstalledMasterVersion::current()
        // looks for the version a successful master:patch-apply last recorded.
        // Inside install_path (resolved just above), never outside it: the
        // record must disappear together with the code it describes when the
        // package is reinstalled or vendor/ is rebuilt.
        if (config('master.patch.version_file') === null) {
            config(['master.patch.version_file' => InstalledMasterVersion::defaultVersionFile(config('master.patch.install_path'))]);
        }

        // Self-registered on the host app's Scheduler: aplikasi bank tidak perlu
        // mengedit routes/console.php atau mendaftarkan scheduled task-nya
        // sendiri, cukup install package (Laravel 11+ tidak lagi punya console
        // Kernel; scheduler dibangun lewat Schedule facade/container binding).
        // booted() dipakai supaya Schedule sudah lengkap dibangun sebelum event
        // ditambahkan. Dibatasi ke runningInConsole() supaya request web biasa
        // tidak ikut membangun objek Schedule ini pada setiap request.
        $this->app->booted(function () {
            if ($this->app->runningInConsole()) {
                $this->app->make(Schedule::class)
                    ->command(ReportFeatureStatus::class)
                    ->everyFifteenMinutes();

                $this->app->make(Schedule::class)
                    ->command(BackupDatabase::class)
                    ->daily();
            }
        });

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

            // Retrofit (Task 16): SATU baris efek samping baru di listener yang
            // sama, tidak mengubah baris audit di atas — claim() menimpa token
            // sesi aktif lain milik akun ini ("kick"), lalu menyimpan token baru
            // ke sesi login ini sendiri supaya tetap valid.
            $this->app->make(SessionGuardService::class)->claim(
                $this->app->make(BankConfig::class)->code(),
                $event->user->getAuthIdentifier(),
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

        // Retrofit (Task 16) — RULING, menyimpang dari literal plan yang
        // menyebut pushMiddleware() (pola sama dengan TrustProxies di atas):
        // pushMiddleware() menambah ke STACK GLOBAL ($this->middleware di
        // Illuminate\Foundation\Http\Kernel), yang dijalankan Pipeline di
        // sendRequestThroughRouter() SEBELUM dispatchToRouter() — yaitu
        // SEBELUM middleware route (termasuk grup 'web': StartSession dkk.)
        // sama sekali belum jalan. EnforceSingleSession butuh
        // $request->session() dan auth()->check() SUDAH siap pakai — kalau
        // didaftarkan lewat pushMiddleware() seperti TrustProxies,
        // $request->session() akan melempar RuntimeException("Session store
        // not set on request") karena StartSession belum sempat jalan.
        // appendMiddlewareToGroup('web', ...) menaruhnya di AKHIR grup 'web'
        // (setelah StartSession dkk., tapi tetap otomatis berlaku di semua
        // route yang memakai grup 'web' tanpa aplikasi bank perlu mengedit
        // apa pun) — mekanisme yang benar untuk middleware yang butuh sesi.
        $this->app[Kernel::class]->appendMiddlewareToGroup('web', EnforceSingleSession::class);
    }
}
