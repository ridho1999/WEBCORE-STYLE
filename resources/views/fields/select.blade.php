<div class="flex flex-col gap-1">
    <label class="block text-sm font-medium text-slate-700">{{ $label }}</label>
    <select wire:model="{{ $binding ?? $key }}"
            class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 shadow-sm transition focus:border-slate-400 focus:outline-none focus:ring-2 focus:ring-slate-200">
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
