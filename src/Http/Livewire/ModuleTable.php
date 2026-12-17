<?php

namespace CoreBank\Master\Http\Livewire;

use CoreBank\Master\Modules\Registry;
use CoreBank\Master\Pagination\CursorPaginator;
use Illuminate\View\View;
use Livewire\Component;

class ModuleTable extends Component
{
    public string $moduleKey;

    public string $bankCode;

    public string $role;

    public ?int $cursor = null;

    public array $rows = [];

    public bool $hasMore = false;

    public array $priorCursors = [];

    /**
     * Cursor to use to fetch the page AFTER the one currently displayed.
     * Not part of the public Interfaces contract (Task 4) — purely an
     * internal bookkeeping detail for nextPage()/previousPage().
     */
    private ?int $nextCursorValue = null;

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
        if (! $this->hasMore) {
            return;
        }

        $this->priorCursors[] = $this->cursor;
        $this->cursor = $this->nextCursorValue;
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
        $module = app(Registry::class)->resolveBase($this->moduleKey);
        $page = app(CursorPaginator::class)->paginate($module->baseQuery(), $cursor, 25);

        $this->rows = $page->items();
        $this->hasMore = $page->hasMore();
        $this->nextCursorValue = $page->nextCursor();
    }

    public function render(): View
    {
        $module = app(Registry::class)->resolveBase($this->moduleKey);

        return view('master::livewire.module-table', [
            'columns' => $module->columns(),
        ]);
    }
}
