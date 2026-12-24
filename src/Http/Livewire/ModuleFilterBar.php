<?php

namespace CoreBank\Master\Http\Livewire;

use CoreBank\Master\Modules\Exceptions\ModuleAccessDeniedException;
use CoreBank\Master\Modules\FeatureGate;
use CoreBank\Master\Modules\Registry;
use CoreBank\Master\Modules\Support\OverrideLocator;
use CoreBank\Master\Services\AuditService;
use CoreBank\Master\Services\MenuPermissionService;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

class ModuleFilterBar extends Component
{
    // Terkunci (temuan reviewer akhir C3): lihat catatan di ModuleTable.
    #[Locked]
    public string $moduleKey;

    #[Locked]
    public string $bankCode;

    #[Locked]
    public string $role;

    public array $active = [];

    public function mount(string $moduleKey, string $bankCode, string $role): void
    {
        $this->moduleKey = $moduleKey;
        $this->bankCode = $bankCode;
        $this->role = $role;

        // Sama seperti ModuleTable::mount()/ModuleForm::mount().
        $this->ensureAccessible();
    }

    private function ensureAccessible(): void
    {
        if (! app(Registry::class)->isAccessible($this->moduleKey, app(FeatureGate::class))) {
            $this->denyAccess('feature_inactive');
        }

        if (! app(MenuPermissionService::class)->canAccess($this->bankCode, $this->role, $this->moduleKey)) {
            $this->denyAccess('permission_denied');
        }
    }

    private function denyAccess(string $reason): void
    {
        app(AuditService::class)->record(
            'access_denied',
            'module',
            $this->moduleKey,
            [],
            ['reason' => $reason, 'bank_code' => $this->bankCode, 'role' => $this->role],
            auth()->id() !== null ? (string) auth()->id() : null,
        );

        throw ModuleAccessDeniedException::forReason($this->moduleKey, $reason);
    }

    public function applyFilter(string $key, mixed $value): void
    {
        if ($value === '' || $value === null) {
            unset($this->active[$key]);
        } else {
            $this->active[$key] = $value;
        }

        $this->dispatch('module-table:filters-updated', filters: $this->active);
    }

    public function clearFilters(): void
    {
        $this->active = [];

        $this->dispatch('module-table:filters-updated', filters: $this->active);
    }

    /**
     * Dipanggil tombol "Terapkan" di view — field partial mengikat langsung
     * ke "active.{key}" lewat wire:model (bukan applyFilter() per keystroke),
     * jadi tombol ini perlu re-dispatch state $active saat ini sekaligus
     * (bukan $dispatch() magic-action di Blade, yang tidak bisa membaca
     * properti komponen sebagai nilai literal di argumennya).
     */
    public function applyFilters(): void
    {
        $this->dispatch('module-table:filters-updated', filters: $this->stripEmptyFilterValues($this->active));
    }

    /**
     * Fix review finding I4: field partials (termasuk date_range) di-bind
     * LANGSUNG ke "active.{key}" lewat wire:model, bukan lewat applyFilter()
     * per keystroke (lihat docblock applyFilters() di atas) — jadi
     * mengosongkan sebuah field lalu klik "Terapkan" sebelumnya mengirim
     * nilai kosong ('' atau ['from'=>'','to'=>'']) APA ADANYA, berbeda dari
     * applyFilter() yang sudah benar membuang filter kosong. Nilai kosong
     * yang lolos itu lalu dipakai whereBetween($col, ['', '']) oleh
     * DateRangeFilterApplier — bukan "tidak memfilter", tapi SEBUAH FILTER
     * (hampir pasti tidak mengembalikan baris apa pun), kebalikan dari
     * yang diharapkan pengguna saat mereka mengosongkan field itu.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function stripEmptyFilterValues(array $filters): array
    {
        return array_filter($filters, static function ($value) {
            if (is_array($value)) {
                return array_filter($value, static fn ($v) => $v !== '' && $v !== null) !== [];
            }

            return $value !== '' && $value !== null;
        });
    }

    public function render(): View
    {
        $module = app(Registry::class)->resolve($this->moduleKey, app(OverrideLocator::class));

        return view('master::livewire.module-filter-bar', [
            'filters' => $module->filters(),
        ]);
    }
}
