<div class="flex flex-col gap-1">
    <label class="block text-sm font-medium text-slate-700">{{ $label }}</label>
    <div class="flex items-center gap-2">
        <input type="date" wire:model="{{ ($binding ?? $key).'.from' }}"
               class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 shadow-sm transition focus:border-slate-400 focus:outline-none focus:ring-2 focus:ring-slate-200">
        <span class="text-sm text-slate-500">s/d</span>
        <input type="date" wire:model="{{ ($binding ?? $key).'.to' }}"
               class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 shadow-sm transition focus:border-slate-400 focus:outline-none focus:ring-2 focus:ring-slate-200">
    </div>
    @error(($binding ?? $key).'.from')
        <span class="text-xs text-red-600">{{ $message }}</span>
    @enderror
    @error(($binding ?? $key).'.to')
        <span class="text-xs text-red-600">{{ $message }}</span>
    @enderror
</div>
