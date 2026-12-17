<?php

namespace CoreBank\Master\Http\Livewire;

use CoreBank\Master\Modules\Registry;
use CoreBank\Master\Modules\Support\OverrideLocator;
use CoreBank\Master\Pagination\CursorPaginator;
use Illuminate\View\View;
use Livewire\Component;

class ModuleTable extends Component
{
    public string $moduleKey;

    public string $bankCode;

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

    public function mount(string $moduleKey, string $bankCode, string $role): void
    {
        $this->moduleKey = $moduleKey;
        $this->bankCode = $bankCode;
        $this->role = $role;
        $this->cursor = null;
        $this->priorCursors = [];

        $this->loadPage($this->cursor);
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

    protected function loadPage(?int $cursor): void
    {
        // Retrofit kritis (Task 8): resolveBase() diganti resolve() supaya file
        // override bank (penuh/kolom/query) di overrides/{modules,columns,queries}/
        // benar-benar dibaca dan berefek di jalur nyata ini — sebelumnya file
        // override tidak pernah dibaca sama sekali lewat ModuleTable.
        $module = app(Registry::class)->resolve($this->moduleKey, app(OverrideLocator::class));
        $page = app(CursorPaginator::class)->paginate($module->baseQuery(), $cursor, 25);

        $this->rows = array_map(
            static fn ($row) => $row->toArray(),
            $page->items()
        );
        $this->hasMore = $page->hasMore();
    }

    public function render(): View
    {
        // Sama seperti loadPage(): resolve() dipakai (bukan resolveBase()) supaya
        // kolom yang ditampilkan konsisten dengan override yang sama yang dipakai
        // untuk memuat baris di atas.
        $module = app(Registry::class)->resolve($this->moduleKey, app(OverrideLocator::class));

        return view('master::livewire.module-table', [
            'columns' => $module->columns(),
        ]);
    }
}
