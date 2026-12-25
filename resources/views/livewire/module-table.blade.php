<div class="rounded-xl border border-slate-200 bg-white shadow-sm overflow-hidden">
    @if ($actions['create'] ?? false)
        <div class="flex justify-end border-b border-slate-200 p-4">
            <button type="button" wire:click="$dispatch('module-form:open-create')"
                    class="inline-flex items-center justify-center rounded-lg px-4 py-2 text-sm font-medium text-white shadow-sm transition hover:opacity-90"
                    style="background-color: var(--brand-primary)">
                + Tambah
            </button>
        </div>
    @endif

    <div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-slate-200">
            <thead class="bg-slate-50">
                <tr>
                    @foreach ($columns as $column)
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">{{ $column['label'] }}</th>
                    @endforeach
                    <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($rows as $row)
                    <tr class="hover:bg-slate-50">
                        @foreach ($columns as $column)
                            <td class="px-4 py-3 text-sm text-slate-700">{{ $row[$column['key']] }}</td>
                        @endforeach
                        <td class="px-4 py-3 text-sm text-slate-700">
                            <div class="flex items-center gap-3">
                                @if ($actions['update'] ?? false)
                                    <button type="button" wire:click="$dispatch('module-form:open-edit', { id: @js($row['id']), row: @js($row) })"
                                            class="font-medium text-slate-700 hover:underline" style="color: var(--brand-primary)">
                                        Ubah
                                    </button>
                                @endif

                                @foreach ($customActions as $actionKey => $definition)
                                    <button type="button" wire:click="runCustomAction('{{ $actionKey }}', {{ json_encode($row['id']) }})"
                                            class="font-medium text-slate-600 hover:underline">
                                        {{ $definition['label'] }}
                                    </button>
                                @endforeach
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="{{ count($columns) + 1 }}" class="px-4 py-10 text-center text-sm text-slate-500">
                            Tidak ada data untuk ditampilkan.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="flex items-center justify-between border-t border-slate-200 p-4">
        <button
            type="button"
            wire:click="previousPage"
            @if (empty($priorCursors)) disabled @endif
            class="inline-flex items-center justify-center rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 shadow-sm transition hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-40 disabled:hover:bg-white"
        >
            Sebelumnya
        </button>

        <button
            type="button"
            wire:click="nextPage"
            @if (! $hasMore) disabled @endif
            class="inline-flex items-center justify-center rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 shadow-sm transition hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-40 disabled:hover:bg-white"
        >
            Berikutnya
        </button>
    </div>
</div>
