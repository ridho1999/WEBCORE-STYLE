<div class="flex flex-col gap-1">
    <label class="text-sm font-medium text-gray-700">{{ $label }}</label>
    <input type="date" wire:model="{{ $binding ?? $key }}" class="border border-gray-300 rounded px-3 py-1.5 text-sm">
</div>
