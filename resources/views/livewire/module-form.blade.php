<div class="rounded-xl border border-slate-200 bg-white p-4 sm:p-6 shadow-sm">
    <h2 class="mb-4 text-sm font-semibold text-slate-900">
        {{ $editingId !== null ? 'Ubah Data' : 'Tambah Data' }}
    </h2>

    <div class="flex flex-col gap-4">
        @foreach ($formFields as $field)
            @include("master::fields.{$field['type']}", [
                'key' => $field['key'],
                'label' => $field['label'],
                'binding' => "values.{$field['key']}",
                'options' => isset($field['source']) ? app(\CoreBank\Master\Modules\Filters\FilterTypeRegistry::class)->resolveSource($field['source']) : [],
            ])
        @endforeach

        <div class="flex items-center gap-2 pt-2">
            <button type="button" wire:click="save"
                    class="inline-flex items-center justify-center rounded-lg px-4 py-2 text-sm font-medium text-white shadow-sm transition hover:opacity-90"
                    style="background-color: var(--brand-primary)">
                Simpan
            </button>
            <button type="button" wire:click="openCreate"
                    class="inline-flex items-center justify-center rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 shadow-sm transition hover:bg-slate-50">
                Batal
            </button>
        </div>
    </div>
</div>
