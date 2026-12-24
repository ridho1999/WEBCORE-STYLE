<div class="flex flex-col gap-4">
    @foreach ($formFields as $field)
        @include("master::fields.{$field['type']}", [
            'key' => $field['key'],
            'label' => $field['label'],
            'binding' => "values.{$field['key']}",
            'options' => isset($field['source']) ? app(\CoreBank\Master\Modules\Filters\FilterTypeRegistry::class)->resolveSource($field['source']) : [],
        ])
    @endforeach

    <div class="flex items-center gap-2">
        <button type="button" wire:click="save" class="px-3 py-1.5 text-sm rounded bg-blue-600 text-white">
            Simpan
        </button>
        <button type="button" wire:click="openCreate" class="px-3 py-1.5 text-sm rounded border border-gray-300">
            Batal
        </button>
    </div>
</div>
