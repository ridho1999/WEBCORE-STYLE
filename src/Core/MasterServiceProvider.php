<?php

namespace CoreBank\Master\Core;

use CoreBank\Master\Console\Commands\BackupDatabase;
use CoreBank\Master\Console\Commands\BackupRestore;
use CoreBank\Master\Console\Commands\EncryptLegacyPii;
use CoreBank\Master\Console\Commands\PatchApply;
use CoreBank\Master\Console\Commands\PatchCheck;
use CoreBank\Master\Console\Commands\ReportFeatureStatus;
use CoreBank\Master\Console\Commands\SetFeatureFlag;
use CoreBank\Master\Console\Commands\SyncFeatures;
use CoreBank\Master\Http\Middleware\CheckFeatureFlag;
use CoreBank\Master\Http\Middleware\CheckModuleFeatureGate;
use CoreBank\Master\Http\Middleware\CheckModulePermission;
use CoreBank\Master\Http\Middleware\EnforceSingleSession;
use CoreBank\Master\Http\Middleware\TrustProxies;
use CoreBank\Master\Http\Livewire\ModuleFilterBar;
use CoreBank\Master\Http\Livewire\ModuleForm;
use CoreBank\Master\Http\Livewire\ModuleTable;
use CoreBank\Master\Http\Livewire\SamsatFundRemittanceDashboard;
use CoreBank\Master\Http\Livewire\SamsatSlipDepositDashboard;
use CoreBank\Master\Modules\Base\BrandModule;
use CoreBank\Master\Modules\Base\DeviceModule;
use CoreBank\Master\Modules\Base\MerchantModule;
use CoreBank\Master\Modules\Base\RoleModule;
use CoreBank\Master\Modules\Base\UserModule;
use CoreBank\Master\Modules\Base\BusinessTypeModule;
use CoreBank\Master\Modules\Base\FeeBasedModule;
use CoreBank\Master\Modules\Base\RewardModule;
use CoreBank\Master\Modules\Base\RewardTaxModule;
use CoreBank\Master\Modules\Base\TransaksiParameterModule;
use CoreBank\Master\Modules\Base\TypeTokoModule;
use CoreBank\Master\Modules\Base\VehicleTypeModule;
use CoreBank\Master\Modules\Base\WasteTypeModule;
use CoreBank\Master\Modules\Base\ReasonMerchantModule;
use CoreBank\Master\Modules\Base\ReasonUnlinkDeviceModule;
use CoreBank\Master\Modules\Base\MembershipPeriodModule;
use CoreBank\Master\Modules\Base\MerchantCategoryModule;
use CoreBank\Master\Modules\Base\ProductModule;
use CoreBank\Master\Modules\Base\InstansiReceiverModule;
use CoreBank\Master\Modules\Base\ReasonBillingWaiverModule;
use CoreBank\Master\Modules\Base\KotaModule;
use CoreBank\Master\Modules\Base\KodeCabangModule;
use CoreBank\Master\Modules\Base\PajakModule;
use CoreBank\Master\Modules\Base\UptSamsatModule;
use CoreBank\Master\Modules\Base\LimitLakupandaiModule;
use CoreBank\Master\Modules\Base\AuditTrailModule;
use CoreBank\Master\Modules\Base\TransactionReportModule;
use CoreBank\Master\Modules\Base\RekapTrxReportModule;
use CoreBank\Master\Modules\Base\LakupandaiSummaryModule;
use CoreBank\Master\Modules\Base\PaymentReportModule;
use CoreBank\Master\Modules\Base\FeebasedMdrReportModule;
use CoreBank\Master\Modules\Base\FeeBasedMdrSummaryModule;
use CoreBank\Master\Modules\Base\SaleReportModule;
use CoreBank\Master\Modules\Base\SamsatV2ReportModule;
use CoreBank\Master\Modules\Base\TransferReportModule;
use CoreBank\Master\Modules\Base\MerchantSummaryModule;
use CoreBank\Master\Modules\Base\PenjualanSummaryModule;
use CoreBank\Master\Modules\Base\PinpadReportModule;
use CoreBank\Master\Modules\Base\PinpadV2ReportModule;
use CoreBank\Master\Modules\Base\FeebasedAgentReportModule;
use CoreBank\Master\Modules\Base\PurchaseReportModule;
use CoreBank\Master\Modules\Base\MarketReportModule;
use CoreBank\Master\Modules\Base\BillingMarketReportModule;
use CoreBank\Master\Modules\Base\PasarSummaryModule;
use CoreBank\Master\Modules\Base\ParkirReportModule;
use CoreBank\Master\Modules\Base\ParkMembershipReportModule;
use CoreBank\Master\Modules\Base\ParkirSummaryModule;
use CoreBank\Master\Modules\Base\EpajakReportModule;
use CoreBank\Master\Modules\Base\EpajakSummaryModule;
use CoreBank\Master\Modules\Base\RetribusiCustomReportModule;
use CoreBank\Master\Modules\Base\RetribusiHewanReportModule;
use CoreBank\Master\Modules\Base\GeneralSummaryModule;
use CoreBank\Master\Modules\Base\HewanSummaryModule;
use CoreBank\Master\Modules\Base\SampahReportModule;
use CoreBank\Master\Modules\Base\BillingSampahReportModule;
use CoreBank\Master\Modules\Base\SampahSummaryModule;
use CoreBank\Master\Modules\Base\BillingHunianReportModule;
use CoreBank\Master\Modules\Base\BillingHunianSummaryModule;
use CoreBank\Master\Modules\Base\TiketReportModule;
use CoreBank\Master\Modules\Base\TiketSummaryModule;
use CoreBank\Master\Modules\Base\PumReportModule;
use CoreBank\Master\Modules\Base\PumPosCaReportModule;
use CoreBank\Master\Modules\Base\PumPoscaSummaryModule;
use CoreBank\Master\Modules\Base\SamsatReportModule;
use CoreBank\Master\Modules\Base\SamsatSummaryModule;
use CoreBank\Master\Modules\Base\MonitoringEdcModule;
use CoreBank\Master\Modules\Base\RekapSummaryModule;
use CoreBank\Master\Modules\Base\InventoryReportModule;
use CoreBank\Master\Modules\Base\StatusMerchantReportModule;
use CoreBank\Master\Modules\Base\StatusTrxReportModule;
use CoreBank\Master\Modules\Base\BankModule;
use CoreBank\Master\Modules\Base\TicketModule;
use CoreBank\Master\Modules\Base\TicketTypeModule;
use CoreBank\Master\Modules\Base\RetribusiGeneralModule;
use CoreBank\Master\Modules\Base\RetribusiGeneralTypeModule;
use CoreBank\Master\Modules\Base\FeebasedProductModule;
use CoreBank\Master\Modules\Base\ParkMembershipModule;
use CoreBank\Master\Modules\Base\TokoModule;
use CoreBank\Master\Modules\Base\WasteMemberModule;
use CoreBank\Master\Modules\Base\PenaltyModule;
use CoreBank\Master\Modules\Base\PenaltyParkModule;
use CoreBank\Master\Modules\Base\SelfAssessmentModule;
use CoreBank\Master\Modules\Base\MerchantCloseModule;
use CoreBank\Master\Modules\Base\MerchantPassiveModule;
use CoreBank\Master\Modules\Exceptions\RendersUserFacingError;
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
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Livewire\Livewire;

class MasterServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(Registry::class, function () {
            $registry = new Registry();
            $registry->register('merchant', MerchantModule::class);
            // Modul bisnis kedua (lihat plan 2026-12-24-master-second-business-module.md,
            // Task 2) — didaftarkan di sini (bukan di Task 8 seperti ditulis plan) karena
            // ModuleTable (Task 7) sudah butuh Registry::resolve('device', ...) bekerja,
            // sebelum route produksi (Task 8) sempat dibuat. Lihat ledger ruling.
            $registry->register('device', DeviceModule::class);
            // Modul bisnis ketiga — Ref sederhana tanpa join lintas-modul atau
            // custom action, membuktikan pola generik tetap berlaku tanpa
            // tambahan apa pun di Registry/ModuleTable/route produksi.
            $registry->register('brand', BrandModule::class);
            // Modul bisnis keempat — katalog role (label), bukan mesin
            // permission; menu_permissions/menu_privilege tetap satu-satunya
            // yang memberi hak akses.
            $registry->register('role', RoleModule::class);
            // Modul bisnis kelima — akun staff bank; password ditangani oleh
            // User::class sendiri (cast 'hashed'), bukan di sini.
            $registry->register('user', UserModule::class);
            // Batch katalog Ref sederhana (bukan hasil fork dari tabel
            // merchant/device/user yang sudah ada modulnya sendiri).
            $registry->register('business_type', BusinessTypeModule::class);
            $registry->register('feebased', FeeBasedModule::class);
            $registry->register('reward', RewardModule::class);
            $registry->register('reward_tax', RewardTaxModule::class);
            $registry->register('transaksi_parameter', TransaksiParameterModule::class);
            $registry->register('type_toko', TypeTokoModule::class);
            $registry->register('vehicle_type', VehicleTypeModule::class);
            $registry->register('waste_type', WasteTypeModule::class);
            $registry->register('reason_merchant', ReasonMerchantModule::class);
            $registry->register('reason_unlink_device', ReasonUnlinkDeviceModule::class);
            $registry->register('membership_period', MembershipPeriodModule::class);
            $registry->register('merchant_category', MerchantCategoryModule::class);
            $registry->register('product', ProductModule::class);
            $registry->register('instansi_receiver', InstansiReceiverModule::class);
            $registry->register('reason_billing_waiver', ReasonBillingWaiverModule::class);
            $registry->register('kota', KotaModule::class);
            $registry->register('kode_cabang', KodeCabangModule::class);
            $registry->register('pajak', PajakModule::class);
            $registry->register('upt_samsat', UptSamsatModule::class);
            $registry->register('limit_lakupandai', LimitLakupandaiModule::class);
            $registry->register('audit_trail', AuditTrailModule::class);
            $registry->register('laporan_transaction', TransactionReportModule::class);
            $registry->register('laporan_rekap_trx', RekapTrxReportModule::class);
            $registry->register('summary_lakupandai', LakupandaiSummaryModule::class);
            $registry->register('laporan_payment', PaymentReportModule::class);
            $registry->register('laporan_feebased_mdr', FeebasedMdrReportModule::class);
            $registry->register('summary_feebased_mdr', FeeBasedMdrSummaryModule::class);
            $registry->register('laporan_sale', SaleReportModule::class);
            $registry->register('laporan_samsat_v2', SamsatV2ReportModule::class);
            $registry->register('laporan_transfer', TransferReportModule::class);
            $registry->register('summary_merchant', MerchantSummaryModule::class);
            $registry->register('summary_penjualan', PenjualanSummaryModule::class);
            $registry->register('laporan_pinpad', PinpadReportModule::class);
            $registry->register('laporan_pinpad_v2', PinpadV2ReportModule::class);
            $registry->register('laporan_feebased_agent', FeebasedAgentReportModule::class);
            $registry->register('laporan_purchase', PurchaseReportModule::class);
            $registry->register('laporan_market', MarketReportModule::class);
            $registry->register('laporan_billing_market', BillingMarketReportModule::class);
            $registry->register('summary_pasar', PasarSummaryModule::class);
            $registry->register('laporan_parkir', ParkirReportModule::class);
            $registry->register('laporan_park_membership', ParkMembershipReportModule::class);
            $registry->register('summary_parkir', ParkirSummaryModule::class);
            $registry->register('laporan_epajak', EpajakReportModule::class);
            $registry->register('summary_epajak', EpajakSummaryModule::class);
            $registry->register('laporan_retribusi_custom', RetribusiCustomReportModule::class);
            $registry->register('laporan_retribusi_hewan', RetribusiHewanReportModule::class);
            $registry->register('summary_general', GeneralSummaryModule::class);
            $registry->register('summary_hewan', HewanSummaryModule::class);
            $registry->register('laporan_sampah', SampahReportModule::class);
            $registry->register('laporan_billing_sampah', BillingSampahReportModule::class);
            $registry->register('summary_sampah', SampahSummaryModule::class);
            $registry->register('laporan_billing_hunian', BillingHunianReportModule::class);
            $registry->register('summary_billing_hunian', BillingHunianSummaryModule::class);
            $registry->register('laporan_tiket', TiketReportModule::class);
            $registry->register('summary_tiket', TiketSummaryModule::class);
            $registry->register('laporan_pum', PumReportModule::class);
            $registry->register('laporan_pum_posca', PumPosCaReportModule::class);
            $registry->register('summary_pum_posca', PumPoscaSummaryModule::class);
            $registry->register('laporan_samsat', SamsatReportModule::class);
            $registry->register('summary_samsat', SamsatSummaryModule::class);
            $registry->register('laporan_status_trx', StatusTrxReportModule::class);
            // Batch Bank NTT — katalog Ref bermodel sudah ada (reff_bank,
            // reff_ticket(_type), reff_general(_type), reff_fee_based_product,
            // park_membership, toko, waste_member) tapi belum punya jalur CRUD
            // terkelola sebelum batch ini.
            $registry->register('bank', BankModule::class);
            $registry->register('ticket', TicketModule::class);
            $registry->register('ticket_type', TicketTypeModule::class);
            $registry->register('retribusi_general', RetribusiGeneralModule::class);
            $registry->register('retribusi_general_type', RetribusiGeneralTypeModule::class);
            $registry->register('feebased_product', FeebasedProductModule::class);
            $registry->register('park_membership', ParkMembershipModule::class);
            $registry->register('toko', TokoModule::class);
            $registry->register('waste_member', WasteMemberModule::class);
            $registry->register('summary_rekap', RekapSummaryModule::class);
            $registry->register('monitoring_edc', MonitoringEdcModule::class);
            $registry->register('laporan_status_merchant', StatusMerchantReportModule::class);
            $registry->register('laporan_inventory', InventoryReportModule::class);
            // Batch Bank NTT (lanjutan) — 7 feature_code Tier-C yang semula
            // "belum didaftarkan (sengaja)": 5 buildable (Penalty, PenaltyPark,
            // SelfAssessment, MerchantClose, MerchantPassive); MENU_MANAGEMENT
            // sudah tergantikan oleh MenuPermissionService/menu_permissions
            // package ini sendiri (bukan diport); USER_EDC ditangguhkan (lihat
            // laporan ke user — menyentuh skema tabel users/auth).
            $registry->register('penalty', PenaltyModule::class);
            $registry->register('penalty_park', PenaltyParkModule::class);
            $registry->register('self_assessment', SelfAssessmentModule::class);
            $registry->register('merchant_close', MerchantCloseModule::class);
            $registry->register('merchant_passive', MerchantPassiveModule::class);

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

        $this->commands([ReportFeatureStatus::class, SetFeatureFlag::class, SyncFeatures::class, BackupDatabase::class, BackupRestore::class, PatchCheck::class, PatchApply::class, EncryptLegacyPii::class]);

        $this->app->singleton(CrashReporterContract::class, LogCrashReporter::class);

        $this->app->singleton(ProcessRunnerContract::class, SymfonyProcessRunner::class);
    }

    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__.'/../../resources/views', 'master');

        // Retrofit (Task 8, plan 2026-12-24) — RULING, menyimpang dari ruling
        // Task 5/6/8 sebelumnya di ledger (yang memakai FQCN langsung di
        // @livewire() karena tidak ada registrasi alias sama sekali): review
        // akhir membuktikan FQCN hanya bekerja untuk render PERTAMA — setiap
        // request Livewire berikutnya (update/aksi) mencari komponen lewat
        // nama yang DIHASILKAN dari namespace package (bukan FQCN mentah),
        // yang tidak cocok apa pun tanpa alias eksplisit, dan gagal dengan
        // ComponentNotFoundException (muncul ke klien sebagai 419/token tidak
        // valid). Livewire::component() di sini adalah satu-satunya tempat
        // yang benar untuk alias ini — dipakai lagi di module-page.blade.php.
        Livewire::component('master::livewire.module-table', ModuleTable::class);
        Livewire::component('master::livewire.module-form', ModuleForm::class);
        Livewire::component('master::livewire.module-filter-bar', ModuleFilterBar::class);
        Livewire::component('master::livewire.samsat-fund-remittance-dashboard', SamsatFundRemittanceDashboard::class);
        Livewire::component('master::livewire.samsat-slip-deposit-dashboard', SamsatSlipDepositDashboard::class);

        // Hanya isi default channel 'crash' kalau aplikasi bank belum mendefinisikan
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

        // Wires CrashReporterContract (bound above in register(), previously a
        // standalone extension point nothing called automatically) into the
        // host app's real exception reporting. reportable() closures run
        // inside Handler::report(), AFTER Laravel's own shouldReport()/
        // $dontReport filtering has already decided this exception is worth
        // reporting at all — so routine ValidationException/404s a host app
        // already excludes are skipped for free, no filtering logic needed
        // here. Context is technical metadata only (bank_code, master_version)
        // — never request body/query/model data — matching the principle
        // already established for master:report-status and audit trail.
        // Deliberately NOT a new sentry/sentry-laravel dependency: see the
        // rejected-approach note in
        // docs/superpowers/specs/2026-12-23-onprem-encryption-observability-design.md
        // ("auto-wiring an SDK into the HOST app's exception handler from
        // inside a package can't be verified without a real app"). Sentry
        // self-hosted is still reachable, same as before: point the 'crash'
        // channel's driver at it in the bank's own config/logging.php.
        // The report() call itself is wrapped in try/catch — a broken or
        // unreachable crash reporter must never become a second unhandled
        // exception on top of the one actually being reported. error_log()
        // (not the Log facade) is the fallback specifically so this failure
        // path never re-enters Laravel's own logging/exception stack.
        $this->app->make(ExceptionHandler::class)->reportable(function (\Throwable $e): void {
            try {
                $this->app->make(CrashReporterContract::class)->report($e, [
                    'bank_code' => $this->app->make(BankConfig::class)->code(),
                    'master_version' => InstalledMasterVersion::current(),
                ]);
            } catch (\Throwable $reportingFailure) {
                error_log('CrashReporterContract::report() failed: '.$reportingFailure->getMessage());
            }
        });

        // Before this, every domain exception in Modules/Exceptions (and the
        // two under Modules/Fields and Modules/Filters) was a plain
        // RuntimeException whose getMessage() is a raw, English, developer-
        // facing string (e.g. "Access to module [merchant] denied: reason.")
        // — when one went uncaught (most commonly ModuleAccessDeniedException
        // thrown from a Livewire AJAX update request, after
        // ensureAccessible() re-checks mid-session and finds access was
        // revoked), that raw string is exactly what reaches the end user
        // (a bank teller/staff), with no Indonesian translation and no
        // visual styling at all.
        //
        // This renderable() is intentionally generic over the
        // RendersUserFacingError marker interface rather than one closure
        // per exception class, so a future domain exception opts in simply
        // by implementing the interface. getMessage() itself is left
        // untouched on every implementing class — it still flows into the
        // reportable() above (crash log) and into AuditService with full
        // technical detail; only the HTTP response shown to the browser is
        // replaced.
        //
        // ModuleValidationException deliberately does NOT implement this
        // interface: it is already caught locally in ModuleForm::save() and
        // converted into field-level Livewire validation errors shown
        // inline via @error(), so it never reaches this handler in normal
        // operation.
        // NOTE: the closure is type-hinted \Throwable, not the
        // RendersUserFacingError interface — Illuminate\Support\Reflector::
        // getParameterClassNames() (which Handler::render() uses to decide
        // which registered renderable() closures to even invoke for a given
        // exception) only resolves ReflectionNamedType/ReflectionUnionType
        // parameter types. An intersection type hint resolves to no type at
        // all, which would make Handler::render() skip this closure
        // entirely for every exception. The instanceof check below does the
        // narrowing instead, and returning null for a non-match lets
        // Laravel's default handling (or another registered renderable())
        // take over, exactly as if this callback were never registered.
        $this->app->make(ExceptionHandler::class)->renderable(function (\Throwable $e) {
            if (! $e instanceof RendersUserFacingError) {
                return null;
            }

            return response()->view('master::errors.module-error', [
                'status' => $e->httpStatus(),
                'title' => $e->userTitle(),
                'message' => $e->userMessage(),
            ], $e->httpStatus());
        });

        // Generic Laravel/Symfony HTTP errors (a mistyped module key hitting
        // the router's own 404 before any of our own code runs, a CSRF-
        // expired 419 on a module form submit, CheckModulePermission's
        // abort(403), etc.) on webcore-style's OWN routes. Deliberately
        // scoped by route name (this package's own "master." naming
        // convention — master.modules.*, master.samsat.*, master.assets.css)
        // rather than applied globally: this package is mounted inside a
        // larger host application, and a package overriding the HOST app's
        // own 404/500/etc. pages for routes it has nothing to do with would
        // be overreach, and would make debugging the host's own unrelated
        // pages harder, not easier. Any route whose name doesn't start with
        // "master." — including a request with no resolved route at all —
        // falls through untouched to the host's own handling.
        $this->app->make(ExceptionHandler::class)->renderable(function (\Throwable $e, Request $request) {
            if (! $e instanceof HttpExceptionInterface) {
                return null;
            }

            $routeName = $request->route()?->getName();

            if (! is_string($routeName) || ! str_starts_with($routeName, 'master.')) {
                return null;
            }

            $status = $e->getStatusCode();
            [$title, $message] = $this->httpErrorCopy($status);

            return response()->view('master::errors.module-error', [
                'status' => $status,
                'title' => $title,
                'message' => $message,
            ], $status);
        });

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
                    ->command(SyncFeatures::class)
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
        // Fitur non-ModuleContract (dashboard Samsat, dsb.) -- lihat
        // doc-comment CheckFeatureFlag untuk kenapa ini terpisah dari
        // module.feature.
        $this->app['router']->aliasMiddleware('feature.flag', CheckFeatureFlag::class);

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

        // Tailwind CSS compiled asset for the shared layout
        // (resources/views/layouts/app.blade.php) — served via a dedicated
        // package route rather than requiring the host bank's app to run
        // `vendor:publish` (which would silently leave the UI unstyled if
        // ever skipped). Self-hosted static file, no CDN (on-prem/air-gapped
        // VMs may have no outbound internet) and no paid asset.
        Route::get('/vendor/core-bank-master/app.css', function () {
            return response()
                ->file(__DIR__.'/../../resources/dist/css/app.css', ['Content-Type' => 'text/css']);
        })->name('master.assets.css');

        // Retrofit (Task 8, plan 2026-12-24): route produksi /modules/{key} yang
        // sebelumnya SENGAJA tidak ada (lihat komentar lama di tests/TestCase.php,
        // dihapus task ini) — satu route per key TERDAFTAR di Registry, bukan satu
        // route wildcard {key}, karena middleware-alias Laravel ("module.feature:$key")
        // adalah string statis yang di-bake saat REGISTRASI route, bukan disubstitusi
        // dari segmen URL (lihat Keputusan Desain spec). bankCode/role diturunkan
        // server-side di sini (BankConfig::code(), auth()->user()?->role), tidak
        // pernah dari input route/query yang dikontrol klien.
        foreach ($this->app->make(Registry::class)->keys() as $key) {
            // Fix review finding C5: closure sebelumnya memanggil
            // $this->app->make(...), yang secara implisit MENANGKAP $this
            // (instance MasterServiceProvider ini) ke dalam closure.
            // `php artisan route:cache` memanggil
            // Laravel\SerializableClosure\SerializableClosure::unsigned()
            // pada setiap closure route, yang mencoba men-serialize seluruh
            // variabel yang ditangkap — termasuk $this, yang membawa
            // $this->app (Container penuh), yang pada gilirannya memegang
            // RouteCollection yang berisi closure route ini sendiri →
            // referensi melingkar → "Maximum call stack size... Infinite
            // recursion?" (dibuktikan nyata lewat
            // SerializableClosure::unsigned($action) + serialize() sebelum
            // fix ini). Helper global app() dipakai di sini justru supaya
            // TIDAK ADA referensi ke $this sama sekali di dalam closure.
            Route::middleware(['web', "module.feature:$key", "module.permission:$key"])
                ->get("/modules/$key", function () use ($key) {
                    $bankCode = app(BankConfig::class)->code();
                    $role = \CoreBank\Master\Support\AuthRole::resolve(auth()->user()?->role);

                    return view('master::module-page', [
                        'moduleKey' => $key,
                        'bankCode' => $bankCode,
                        // Fix 2026-12-25: auth()->user()->role bisa berupa
                        // objek relasi Eloquent (lihat AuthRole), bukan
                        // selalu string -- lihat dokumentasi di sana.
                        'role' => $role,
                        'navItems' => app(\CoreBank\Master\Support\ModuleNavigationBuilder::class)->build($bankCode, $role ?? ''),
                        'activeModuleKey' => $key,
                    ]);
                })
                ->name("master.modules.$key");
        }

        // Dashboard Samsat: BUKAN ModuleContract (lihat doc-comment
        // SamsatFundRemittanceDashboard/SamsatSlipDepositDashboard), jadi
        // route-nya didaftarkan manual di sini, bukan lewat loop
        // Registry::keys() di atas. feature.flag dipakai alih-alih
        // module.feature supaya tidak perlu mendaftarkan dashboard ini
        // sebagai ModuleContract palsu hanya demi lolos Registry::has().
        Route::middleware(['web', 'feature.flag:samsat_rekonsiliasi_dana', 'module.permission:samsat_rekonsiliasi_dana'])
            ->get('/samsat/rekonsiliasi-dana', function () {
                $bankCode = app(BankConfig::class)->code();
                $role = \CoreBank\Master\Support\AuthRole::resolve(auth()->user()?->role);

                return view('master::samsat-fund-remittance-page', [
                    'bankCode' => $bankCode,
                    'role' => $role,
                    'navItems' => app(\CoreBank\Master\Support\ModuleNavigationBuilder::class)->build($bankCode, $role ?? ''),
                    'activeModuleKey' => 'samsat_rekonsiliasi_dana',
                ]);
            })
            ->name('master.samsat.fund-remittance.page');

        Route::middleware(['web', 'feature.flag:samsat_rekonsiliasi_dana', 'module.permission:samsat_rekonsiliasi_dana'])
            ->get('/samsat/rekonsiliasi-dana/export/{jenis}', [\CoreBank\Master\Http\Controllers\SamsatExportController::class, 'fundRemittance'])
            ->name('master.samsat.fund-remittance.export');

        Route::middleware(['web', 'feature.flag:samsat_slip_deposit', 'module.permission:samsat_slip_deposit'])
            ->get('/samsat/slip-deposit', function () {
                $bankCode = app(BankConfig::class)->code();
                $role = \CoreBank\Master\Support\AuthRole::resolve(auth()->user()?->role);

                return view('master::samsat-slip-deposit-page', [
                    'bankCode' => $bankCode,
                    'role' => $role,
                    'navItems' => app(\CoreBank\Master\Support\ModuleNavigationBuilder::class)->build($bankCode, $role ?? ''),
                    'activeModuleKey' => 'samsat_slip_deposit',
                ]);
            })
            ->name('master.samsat.slip-deposit.page');

        Route::middleware(['web', 'feature.flag:samsat_slip_deposit', 'module.permission:samsat_slip_deposit'])
            ->get('/samsat/slip-deposit/export/{jenis}', [\CoreBank\Master\Http\Controllers\SamsatExportController::class, 'slipDeposit'])
            ->name('master.samsat.slip-deposit.export');
    }

    /**
     * Friendly Indonesian [title, message] copy for a generic HTTP status
     * code, used by the "master."-route-scoped renderable() registered in
     * boot() above. Falls back to a generic pair for any status this
     * package doesn't have specific copy for, rather than leaking an English
     * default reason phrase.
     *
     * @return array{0: string, 1: string}
     */
    private function httpErrorCopy(int $status): array
    {
        return match ($status) {
            403 => ['Akses Ditolak', 'Anda tidak memiliki izin untuk mengakses halaman ini.'],
            404 => ['Halaman Tidak Ditemukan', 'Halaman yang Anda tuju tidak ditemukan atau sudah tidak tersedia.'],
            419 => ['Sesi Berakhir', 'Sesi Anda telah berakhir. Silakan muat ulang halaman dan coba lagi.'],
            422 => ['Permintaan Tidak Valid', 'Data yang Anda kirim tidak valid. Silakan periksa kembali dan coba lagi.'],
            429 => ['Terlalu Banyak Permintaan', 'Anda telah melakukan terlalu banyak permintaan. Silakan tunggu sejenak dan coba lagi.'],
            503 => ['Sedang Pemeliharaan', 'Layanan sedang dalam pemeliharaan. Silakan coba lagi beberapa saat lagi.'],
            500 => ['Kesalahan Server', 'Terjadi kesalahan pada sistem. Tim teknis kami telah diberi tahu.'],
            default => ['Terjadi Kesalahan', 'Terjadi kesalahan saat memproses permintaan Anda. Silakan coba lagi.'],
        };
    }
}
