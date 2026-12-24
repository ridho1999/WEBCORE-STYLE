<div class="flex flex-col gap-1">
    <label class="text-sm font-medium text-gray-700">{{ $label }}</label>
    <select wire:model="{{ $binding ?? $key }}" class="border border-gray-300 rounded px-3 py-1.5 text-sm">
        {{-- Fix review finding I3: tanpa opsi kosong, tidak ada cara mengosongkan
             field select (brand, filter, dll.) lewat UI selain tombol Reset
             (ModuleFilterBar) — ModuleForm bahkan tidak punya tombol Reset sama
             sekali, jadi field select di form TIDAK PERNAH bisa dikosongkan. --}}
        <option value="">—</option>
        @foreach ($options as $value => $optionLabel)
            <option value="{{ $value }}">{{ $optionLabel }}</option>
        @endforeach
    </select>
    @error($binding ?? $key)
        <span class="text-xs text-red-600">{{ $message }}</span>
    @enderror
</div>
