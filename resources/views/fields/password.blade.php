<div class="flex flex-col gap-1">
    <label class="text-sm font-medium text-gray-700">{{ $label }}</label>
    <input type="password" autocomplete="new-password" wire:model="{{ $binding ?? $key }}" class="border border-gray-300 rounded px-3 py-1.5 text-sm">
    @error($binding ?? $key)
        <span class="text-xs text-red-600">{{ $message }}</span>
    @enderror
</div>
