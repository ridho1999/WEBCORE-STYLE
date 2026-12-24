<div class="flex flex-col gap-1">
    <label class="text-sm font-medium text-gray-700">{{ $label }}</label>
    <div class="flex items-center gap-2">
        <input type="date" wire:model="{{ ($binding ?? $key).'.from' }}" class="border border-gray-300 rounded px-3 py-1.5 text-sm">
        <span class="text-sm text-gray-500">s/d</span>
        <input type="date" wire:model="{{ ($binding ?? $key).'.to' }}" class="border border-gray-300 rounded px-3 py-1.5 text-sm">
    </div>
    @error(($binding ?? $key).'.from')
        <span class="text-xs text-red-600">{{ $message }}</span>
    @enderror
    @error(($binding ?? $key).'.to')
        <span class="text-xs text-red-600">{{ $message }}</span>
    @enderror
</div>
