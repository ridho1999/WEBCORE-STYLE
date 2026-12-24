<?php

namespace CoreBank\Master\Http\Livewire;

use CoreBank\Master\Modules\Exceptions\ModuleAccessDeniedException;
use CoreBank\Master\Modules\FeatureGate;
use CoreBank\Master\Services\AuditService;
use CoreBank\Master\Services\MenuPermissionService;
use CoreBank\Master\Services\SamsatSlipDepositService;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Dashboard "slip setoran" per instansi penerima -- tab breakdown kategori
 * kendaraan + matriks asal kab/kota. Akun ter-scope (instansi_receiver_id
 * terisi) hanya melihat instansinya sendiri dan tidak bisa mengganti
 * $filters['recipient']/['kabupaten'] lewat apa pun: SamsatSlipDepositService
 * ::resolveContext() sendiri yang menegakkan ini di sisi service (lihat
 * doc-comment di sana) -- komponen ini TIDAK mencoba menegakkannya lagi di
 * sisi UI, supaya tidak ada dua sumber kebenaran untuk aturan keamanan yang
 * sama.
 *
 * BUKAN ModuleContract, dengan alasan yang sama seperti
 * SamsatFundRemittanceDashboard (lihat doc-comment di sana).
 */
class SamsatSlipDepositDashboard extends Component
{
    public const MODULE_KEY = 'samsat_slip_deposit';

    #[Locked]
    public string $bankCode;

    #[Locked]
    public string $role;

    /**
     * @var array<string, string>
     */
    public array $filters = [
        'startDate' => '',
        'endDate' => '',
        'recipient' => '',
        'kabupaten' => '',
    ];

    public array $page = [];

    public function mount(string $bankCode, string $role): void
    {
        $this->bankCode = $bankCode;
        $this->role = $role;
        $this->filters['startDate'] = now()->startOfMonth()->format('Y-m-d');
        $this->filters['endDate'] = now()->addDay()->format('Y-m-d');
        $this->loadData();
    }

    public function applyFilters(): void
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

        $service = app(SamsatSlipDepositService::class);
        $request = (object) $this->filters;

        $this->page = $service->getPageData($request);
    }

    public function render(): View
    {
        return view('master::livewire.samsat-slip-deposit-dashboard');
    }
}
