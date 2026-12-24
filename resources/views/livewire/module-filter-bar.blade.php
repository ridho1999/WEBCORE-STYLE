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
        <button type="button" wire:click="applyFilters" class="px-3 py-1.5 text-sm rounded bg-blue-600 text-white">
            Terapkan
        </button>
        <button type="button" wire:click="clearFilters" class="px-3 py-1.5 text-sm rounded border border-gray-300">
            Reset
        </button>
    </div>
</div>
