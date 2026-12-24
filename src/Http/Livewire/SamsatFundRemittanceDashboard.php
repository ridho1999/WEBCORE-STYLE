<?php

namespace CoreBank\Master\Http\Livewire;

use CoreBank\Master\Modules\Exceptions\ModuleAccessDeniedException;
use CoreBank\Master\Modules\FeatureGate;
use CoreBank\Master\Services\AuditService;
use CoreBank\Master\Services\MenuPermissionService;
use CoreBank\Master\Services\SamsatFundRemittanceService;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Dashboard rekonsiliasi dana Samsat untuk tim ops/finance (akses penuh
 * atau ter-scope lewat SamsatFundRemittanceService::receiverScope()).
 *
 * BUKAN ModuleContract: data di sini pivot/ledger (ringkasan per instansi,
 * matriks distribusi asal x tujuan, ledger rekonsiliasi dengan baris
 * keterangan format bebas) -- bukan baris datar yang cocok dengan
 * ModuleTable/ModuleFilterBar/ModuleForm. Investigasi mekanisme "override
 * penuh" (lihat dokumen desain) menunjukkan mekanisme itu hanya menukar
 * implementasi ModuleContract, tetap lewat pipeline Livewire ModuleTable
 * yang sama -- tidak membantu untuk bentuk data ini. Jadi komponen ini
 * BUKAN terdaftar lewat Registry/ModuleContract, melainkan route + gate
 * sendiri (feature.flag + module.permission dengan module key
 * 'samsat_rekonsiliasi_dana'), mengikuti pola yang sama persis (re-check
 * akses di setiap method publik yang bisa memuat ulang data, bukan cuma di
 * mount()) seperti ModuleTable::ensureAccessible()/loadPage().
 */
class SamsatFundRemittanceDashboard extends Component
{
    public const MODULE_KEY = 'samsat_rekonsiliasi_dana';

    #[Locked]
    public string $bankCode;

    #[Locked]
    public string $role;

    public string $activeTab = 'ringkasan';

    /**
     * @var array<string, string>
     */
    public array $filters = [
        'startDate' => '',
        'endDate' => '',
        'instansi' => 'all',
        'upt_samsat' => 'all',
        'kota' => 'all',
        'mid' => 'all',
        'asal' => 'all',
        'penerima' => 'all',
    ];

    public array $summary = [];

    public array $distribusiProvinsi = [];

    public array $distribusiOpsen = [];

    public array $rincianPelimpahan = [];

    public function mount(string $bankCode, string $role): void
    {
        $this->bankCode = $bankCode;
        $this->role = $role;
        $this->filters['startDate'] = now()->startOfMonth()->format('Y-m-d');
        $this->filters['endDate'] = now()->addDay()->format('Y-m-d');
        $this->loadData();
    }

    public function setTab(string $tab): void
    {
        $this->ensureAccessible();
        $this->activeTab = $tab;
    }

    public function applyFilters(): void
    {
        $this->loadData();
    }

    #[On('samsat-fund-remittance:refresh')]
    public function refresh(): void
    {
        $this->loadData();
    }

    private function ensureAccessible(): void
    {
        if (! app(FeatureGate::class)->isActive(self::MODULE_KEY)) {
            $this->denyAccess('feature_inactive');
        }

        if (! app(MenuPermissionService::class)->canAccess($this->bankCode, $this->role, self::MODULE_KEY)) {
            $this->denyAccess('permission_denied');
        }
    }

    private function denyAccess(string $reason): void
    {
        app(AuditService::class)->record(
            'access_denied',
            'module',
            self::MODULE_KEY,
            [],
            ['reason' => $reason, 'bank_code' => $this->bankCode, 'role' => $this->role],
            auth()->id() !== null ? (string) auth()->id() : null,
        );

        throw ModuleAccessDeniedException::forReason(self::MODULE_KEY, $reason);
    }

    private function loadData(): void
    {
        $this->ensureAccessible();

        $service = app(SamsatFundRemittanceService::class);
        $request = (object) $this->filters;

        $this->summary = $service->getSummaryData($request);
        $this->distribusiProvinsi = $service->getDistribusiProvinsiData($request);
        $this->distribusiOpsen = $service->getDistribusiOpsenData($request);
        $this->rincianPelimpahan = $service->getRincianPelimpahanData($request);
    }

    public function render(): View
    {
        return view('master::livewire.samsat-fund-remittance-dashboard');
    }
}
