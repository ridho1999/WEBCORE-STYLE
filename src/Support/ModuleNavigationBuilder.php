<?php

namespace CoreBank\Master\Support;

use CoreBank\Master\Modules\FeatureGate;
use CoreBank\Master\Modules\Registry;
use CoreBank\Master\Services\MenuPermissionService;

/**
 * Builds the sidebar nav for the shared layout (resources/views/layouts/app.blade.php):
 * every registered module key the current bank+role combination may both see
 * (feature-active) and open (permission-allowed).
 *
 * Deliberately two bulk queries total, never one exists() check per module
 * key — Registry::keys() already lists 70+ modules, and a per-key check (as
 * FeatureGate::isActive()/MenuPermissionService::canAccess() do, correctly,
 * for a single-module route guard) would mean 140+ queries on every page
 * load just to draw the sidebar. FeatureGate::activeKeys() and
 * MenuPermissionService::allowedKeys() exist specifically for this caller.
 */
final class ModuleNavigationBuilder
{
    public function __construct(
        private readonly Registry $registry,
        private readonly FeatureGate $gate,
        private readonly MenuPermissionService $permissions,
    ) {}

    /**
     * @return array<int, array{key: string, label: string, url: string}>
     */
    public function build(string $bankCode, string $role): array
    {
        $keys = $this->registry->keys();

        $activeKeys = $this->gate->activeKeys($keys);
        $allowedKeys = $this->permissions->allowedKeys($bankCode, $role, $keys);

        $accessible = array_values(array_intersect($activeKeys, $allowedKeys));
        sort($accessible);

        $items = array_map(fn (string $key): array => [
            'key' => $key,
            'label' => $this->label($key),
            'url' => route("master.modules.$key"),
        ], $accessible);

        return [...$items, ...$this->samsatItems($bankCode, $role)];
    }

    /**
     * The two Samsat dashboards are deliberately not ModuleContract/Registry
     * entries (see SamsatFundRemittanceDashboard/SamsatSlipDepositDashboard
     * doc-comments — pivot-shaped data doesn't fit ModuleTable), so they
     * can't come from Registry::keys() above. Only two fixed keys, so a
     * per-key check here is fine — the N+1 concern build() guards against
     * is specifically about a check per REGISTERED MODULE (70+), not a
     * small fixed list.
     *
     * @return array<int, array{key: string, label: string, url: string}>
     */
    private function samsatItems(string $bankCode, string $role): array
    {
        $items = [];

        if ($this->gate->isActive('samsat_rekonsiliasi_dana')
            && $this->permissions->canAccess($bankCode, $role, 'samsat_rekonsiliasi_dana')) {
            $items[] = [
                'key' => 'samsat_rekonsiliasi_dana',
                'label' => 'Rekonsiliasi Dana Samsat',
                'url' => route('master.samsat.fund-remittance.page'),
            ];
        }

        if ($this->gate->isActive('samsat_slip_deposit')
            && $this->permissions->canAccess($bankCode, $role, 'samsat_slip_deposit')) {
            $items[] = [
                'key' => 'samsat_slip_deposit',
                'label' => 'Slip Deposit Samsat',
                'url' => route('master.samsat.slip-deposit.page'),
            ];
        }

        return $items;
    }

    private function label(string $key): string
    {
        return ucwords(str_replace(['_', '-'], ' ', $key));
    }
}
