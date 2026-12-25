<div class="flex flex-col gap-1">
    <div class="flex items-center gap-2">
        <input type="checkbox" wire:model="{{ $binding ?? $key }}"
               class="h-4 w-4 rounded border-slate-300 text-slate-700 focus:ring-2 focus:ring-slate-200">
        <label class="text-sm font-medium text-slate-700">{{ $label }}</label>
    </div>
    @error($binding ?? $key)
        <span class="text-xs text-red-600">{{ $message }}</span>
    @enderror
</div>
