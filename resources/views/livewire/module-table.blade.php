<div class="overflow-x-auto">
    @if ($actions['create'] ?? false)
        <div class="flex justify-end mb-2">
            <button type="button" wire:click="$dispatch('module-form:open-create')" class="px-3 py-1.5 text-sm rounded bg-blue-600 text-white">
                + Tambah
            </button>
        </div>
    @endif

    <table class="min-w-full divide-y divide-gray-200">
        <thead>
            <tr>
                @foreach ($columns as $column)
                    <th class="px-4 py-2 text-left text-xs font-semibold text-gray-600">{{ $column['label'] }}</th>
                @endforeach
                <th class="px-4 py-2 text-left text-xs font-semibold text-gray-600">Aksi</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-gray-100">
            @foreach ($rows as $row)
                <tr>
                    @foreach ($columns as $column)
                        <td class="px-4 py-2 text-sm text-gray-800">{{ $row[$column['key']] }}</td>
                    @endforeach
                    <td class="px-4 py-2 text-sm text-gray-800">
                        <div class="flex items-center gap-2">
                            @if ($actions['update'] ?? false)
                                <button type="button" wire:click="$dispatch('module-form:open-edit', {{ 'id: ' . json_encode($row['id']) . ', row: ' . json_encode($row) }})" class="text-blue-600">
                                    Edit
                                </button>
                            @endif

                            @foreach ($customActions as $actionKey => $definition)
                                <button type="button" wire:click="runCustomAction('{{ $actionKey }}', {{ json_encode($row['id']) }})" class="text-gray-700">
                                    {{ $definition['label'] }}
                                </button>
                            @endforeach
                        </div>
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <div class="flex items-center justify-between mt-4">
        <button
            type="button"
            wire:click="previousPage"
            @if (empty($priorCursors)) disabled @endif
            class="px-3 py-1.5 text-sm rounded border border-gray-300 disabled:opacity-40"
        >
            Sebelumnya
        </button>

        <button
            type="button"
            wire:click="nextPage"
            @if (! $hasMore) disabled @endif
            class="px-3 py-1.5 text-sm rounded border border-gray-300 disabled:opacity-40"
        >
            Berikutnya
        </button>
    </div>
</div>
