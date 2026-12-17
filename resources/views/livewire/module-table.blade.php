<div class="overflow-x-auto">
    <table class="min-w-full divide-y divide-gray-200">
        <thead>
            <tr>
                @foreach ($columns as $column)
                    <th class="px-4 py-2 text-left text-xs font-semibold text-gray-600">{{ $column['label'] }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody class="divide-y divide-gray-100">
            @foreach ($rows as $row)
                <tr>
                    @foreach ($columns as $column)
                        <td class="px-4 py-2 text-sm text-gray-800">{{ $row->{$column['key']} }}</td>
                    @endforeach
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
