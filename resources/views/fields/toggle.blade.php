<div class="flex flex-col gap-1">
    <div class="flex items-center gap-2">
        <input type="checkbox" wire:model="{{ $binding ?? $key }}" class="rounded border-gray-300">
        <label class="text-sm font-medium text-gray-700">{{ $label }}</label>
    </div>
    @error($binding ?? $key)
        <span class="text-xs text-red-600">{{ $message }}</span>
    @enderror
</div>
