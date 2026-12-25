<div class="flex flex-col gap-1">
    <label class="block text-sm font-medium text-slate-700">{{ $label }}</label>
    <input type="password" autocomplete="new-password" wire:model="{{ $binding ?? $key }}"
           class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 shadow-sm transition focus:border-slate-400 focus:outline-none focus:ring-2 focus:ring-slate-200">
    @error($binding ?? $key)
        <span class="text-xs text-red-600">{{ $message }}</span>
    @enderror
</div>
