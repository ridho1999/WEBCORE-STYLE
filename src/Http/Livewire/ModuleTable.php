<?php

namespace CoreBank\Master\Http\Livewire;

use CoreBank\Master\Modules\Contracts\ModuleContract;
use CoreBank\Master\Modules\Exceptions\ModuleAccessDeniedException;
use CoreBank\Master\Modules\FeatureGate;
use CoreBank\Master\Modules\Filters\FilterTypeRegistry;
use CoreBank\Master\Modules\Registry;
use CoreBank\Master\Modules\Support\OverrideLocator;
use CoreBank\Master\Pagination\CursorPaginator;
use CoreBank\Master\Services\AuditService;
use CoreBank\Master\Services\CustomActionService;
use CoreBank\Master\Services\MenuPermissionService;
use CoreBank\Master\Services\SensitiveDataService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

class ModuleTable extends Component
{
    // Terkunci (temuan reviewer akhir C3): tanpa #[Locked], properti publik
    // ini bisa ditimpa klien lewat payload "updates" pada request Livewire
    // mana pun (bukan hanya saat mount()) — role='admin' yang dikirim
    // langsung lewat payload itu terbukti BISA melewati pengecekan izin
    // customAction (lihat ledger ruling), melanggar Global Constraint
    // "bankCode/role HARUS diturunkan server-side ... tidak pernah dari
    // input ... yang dikontrol klien". #[Locked] membuat Livewire menolak
    // setiap percobaan menimpa properti ini dari sisi klien.
    #[Locked]
    public string $moduleKey;

    #[Locked]
    public string $bankCode;

    #[Locked]
    public string $role;

    /**
     * Cursor used to fetch the page CURRENTLY DISPLAYED in $rows.
     */
    public ?int $cursor = null;

    /**
     * Always exactly one page of plain associative arrays (never Eloquent
     * model objects — Livewire only hydrates/dehydrates public properties
     * between requests via its own synthesizers, and a plain array of
     * scalars/arrays round-trips predictably across that boundary, unlike
     * embedded model objects). Replaced wholesale on every page change,
     * never appended to.
     */
    public array $rows = [];

    public bool $hasMore = false;

    /**
     * Stack of cursor values (not rows) used to fetch each PRIOR page, so
     * previousPage() can go back without re-deriving anything.
     */
    public array $priorCursors = [];

    /**
     * key=>value aktif dari ModuleFilterBar (Task 6), diterapkan ke
     * baseQuery() di loadPage() sebelum paginasi.
     */
    public array $activeFilters = [];

    public function mount(string $moduleKey, string $bankCode, string $role): void
    {
        $this->moduleKey = $moduleKey;
        $this->bankCode = $bankCode;
        $this->role = $role;
        $this->cursor = null;
        $this->priorCursors = [];

        // Retrofit (Task 12), diperluas oleh fix review finding I6:
        // middleware route (module.feature/module.permission) hanya
        // membungkus request HTTP PERTAMA yang merender halaman. Interaksi
        // Livewire berikutnya (nextPage/previousPage/refresh/updateFilters)
        // lewat endpoint internal Livewire, BUKAN lewat route yang
        // dibungkus middleware itu — ensureAccessible() dipanggil DI DALAM
        // loadPage() (bukan hanya di sini, di mount()) persis supaya
        // pencabutan fitur/izin SETELAH mount() juga berlaku di setiap
        // jalur yang memuat ulang data, bukan cuma render pertama.
        $this->loadPage($this->cursor);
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

    public function nextPage(): void
    {
        if (! $this->hasMore || empty($this->rows)) {
            return;
        }

        // The next cursor is simply the id of the last row already on
        // screen — CursorPaginator orders by id and the next page starts
        // right after it. Deriving it from $rows (public, persisted)
        // avoids any extra query and avoids relying on hidden state that
        // would not survive Livewire's hydrate/dehydrate cycle between
        // this call and the mount() that loaded the current page.
        $lastRow = end($this->rows);
        $nextCursor = $lastRow['id'];

        $this->priorCursors[] = $this->cursor;
        $this->cursor = $nextCursor;
        $this->loadPage($this->cursor);
    }

    public function previousPage(): void
    {
        if (empty($this->priorCursors)) {
            return;
        }

        $this->cursor = array_pop($this->priorCursors);
        $this->loadPage($this->cursor);
    }

    #[On('module-table:filters-updated')]
    public function updateFilters(array $filters): void
    {
        // Fix review finding I4 (lapis pertahanan kedua): ModuleFilterBar
        // kini sudah membuang nilai kosong sebelum dispatch, tapi
        // "module-table:filters-updated" adalah event Livewire biasa —
        // apa pun bisa men-dispatch-nya, bukan cuma ModuleFilterBar. Dibuang
        // lagi di sini supaya ModuleTable tidak pernah menjalankan
        // whereBetween($col, ['', '']) atau where($col, '') dari sumber
        // mana pun.
        $this->activeFilters = $this->stripEmptyFilterValues($filters);
        $this->cursor = null;
        $this->priorCursors = [];
        $this->loadPage(null);
    }

    /**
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

    #[On('module-table:refresh')]
    public function refresh(): void
    {
        $this->loadPage($this->cursor);
    }

    public function runCustomAction(string $actionKey, int|string $id): void
    {
        // 2026-12-26 audit finding: CustomActionService::run() only checks
        // the custom action's OWN permission key (by design — see its own
        // docblock), never a substitute for the base module's feature-gate/
        // permission check. ensureAccessible() used to only run afterwards,
        // as a side effect of loadPage() reloading the table — by then the
        // action had already executed. A menu_permissions row granting just
        // the custom-action key (e.g. 'device.unlink_device'), without the
        // base 'device' permission, or with the 'device' feature flag
        // outright deactivated, let the action run anyway via a direct
        // Livewire call. Must run before the action, not only after.
        $this->ensureAccessible();

        $module = app(Registry::class)->resolve($this->moduleKey, app(OverrideLocator::class));

        app(CustomActionService::class)->run($module, $actionKey, $id, $this->bankCode, $this->role);

        $this->loadPage($this->cursor);
    }

    protected function loadPage(?int $cursor): void
    {
        // Fix review finding I6: dipindahkan ke sini (bukan hanya di
        // mount()) supaya setiap jalur yang memuat ulang data
        // (nextPage/previousPage/refresh/updateFilters/runCustomAction,
        // bukan cuma render pertama) ikut memeriksa ulang apakah fitur
        // masih aktif dan role masih diizinkan — reviewer membuktikan
        // bahwa mencabut izin SETELAH mount() tidak menghentikan refresh()
        // tetap memuat baris baru selama ensureAccessible() hanya berjalan
        // sekali di mount().
        $this->ensureAccessible();

        // Retrofit kritis (Task 8): resolveBase() diganti resolve() supaya file
        // override bank (penuh/kolom/query) di overrides/{modules,columns,queries}/
        // benar-benar dibaca dan berefek di jalur nyata ini — sebelumnya file
        // override tidak pernah dibaca sama sekali lewat ModuleTable.
        $module = app(Registry::class)->resolve($this->moduleKey, app(OverrideLocator::class));
        $query = $this->applyActiveFilters($module);
        $page = app(CursorPaginator::class)->paginate($query, $cursor, 25);

        $rows = array_map(
            static fn ($row) => $row->toArray(),
            $page->items()
        );

        // Retrofit (Task 11 — celah PDP): sebelum ini, kolom yang dideklarasikan
        // model sebagai sensitif (sensitiveKeys()) hanya tersamar di audit log dan
        // export — TETAP PLAINTEXT di satu-satunya tampilan list yang benar-benar
        // dipakai user. Dipanggil di sini (satu-satunya titik $rows diisi, lihat
        // Task 4 retrofit yang memusatkan mount()/nextPage()/previousPage() ke
        // loadPage() ini) supaya tidak ada jalur navigasi yang luput.
        $this->rows = $this->maskSensitiveRows($rows, $module);
        $this->hasMore = $page->hasMore();
    }

    private function applyActiveFilters(ModuleContract $module): Builder
    {
        $query = $module->baseQuery();

        if (empty($this->activeFilters)) {
            return $query;
        }

        $filterDefs = array_column($module->filters(), 'type', 'key');

        foreach ($this->activeFilters as $key => $value) {
            if (! isset($filterDefs[$key])) {
                continue;
            }

            $query = app(FilterTypeRegistry::class)->applierFor($filterDefs[$key])->apply($query, $key, $value);
        }

        return $query;
    }

    private function maskSensitiveRows(array $rows, ModuleContract $module): array
    {
        $model = $module->baseQuery()->getModel();

        if (! method_exists($model, 'sensitiveKeys')) {
            return $rows;
        }

        $sensitiveKeys = $model->sensitiveKeys();

        return array_map(
            static fn ($row) => app(SensitiveDataService::class)->mask($row, $sensitiveKeys),
            $rows
        );
    }

    public function render(): View
    {
        // Sama seperti loadPage(): resolve() dipakai (bukan resolveBase()) supaya
        // kolom yang ditampilkan konsisten dengan override yang sama yang dipakai
        // untuk memuat baris di atas.
        $module = app(Registry::class)->resolve($this->moduleKey, app(OverrideLocator::class));

        return view('master::livewire.module-table', [
            'columns' => $module->columns(),
            'actions' => $module->actions(),
            // Hanya custom action yang izinnya SENDIRI (definition['permission'])
            // dipunyai bankCode/role saat ini yang dirender sebagai tombol —
            // defense in depth: CustomActionService::run() (dipanggil dari
            // runCustomAction() di atas) memeriksa ulang izin yang sama
            // server-side terlepas dari apakah tombolnya pernah dirender.
            'customActions' => array_filter(
                $module->customActions(),
                fn (array $def) => app(MenuPermissionService::class)->canAccess($this->bankCode, $this->role, $def['permission']),
            ),
        ]);
    }
}
