<div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
    <div class="flex flex-wrap items-end gap-4">
        @foreach ($filters as $filter)
            @include("master::fields.{$filter['type']}", [
                'key' => $filter['key'],
                'label' => $filter['label'],
                'binding' => "active.{$filter['key']}",
                'options' => isset($filter['source']) ? app(\CoreBank\Master\Modules\Filters\FilterTypeRegistry::class)->resolveSource($filter['source']) : [],
            ])
        @endforeach

        <div class="flex items-center gap-2">
            <button type="button" wire:click="applyFilters"
                    class="inline-flex items-center justify-center rounded-lg px-4 py-2 text-sm font-medium text-white shadow-sm transition hover:opacity-90"
                    style="background-color: var(--brand-primary)">
                Terapkan
            </button>
            <button type="button" wire:click="clearFilters"
                    class="inline-flex items-center justify-center rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 shadow-sm transition hover:bg-slate-50">
                Reset
            </button>
        </div>
    </div>
</div>
