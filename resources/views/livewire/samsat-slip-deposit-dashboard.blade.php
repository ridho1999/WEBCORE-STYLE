<div class="space-y-4">
    @if (($page['rc'] ?? 1) !== 0)
        <div data-state="unresolvable" class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-800 shadow-sm">
            {{ $page['rm'] ?? 'Akun ini tidak terhubung ke instansi penerima manapun.' }}
        </div>
    @else
        <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
            <form wire:submit.prevent="applyFilters" class="flex flex-wrap items-end gap-3">
                <div class="flex flex-col gap-1">
                    <label class="text-sm font-medium text-slate-700">Dari Tanggal</label>
                    <input type="date" wire:model="filters.startDate"
                           class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 shadow-sm focus:border-slate-400 focus:outline-none focus:ring-2 focus:ring-slate-200">
                </div>
                <div class="flex flex-col gap-1">
                    <label class="text-sm font-medium text-slate-700">Sampai Tanggal</label>
                    <input type="date" wire:model="filters.endDate"
                           class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 shadow-sm focus:border-slate-400 focus:outline-none focus:ring-2 focus:ring-slate-200">
                </div>

                @if ($page['context']['full_access'])
                    <div class="flex flex-col gap-1">
                        <label class="text-sm font-medium text-slate-700">Penerima</label>
                        <select wire:model="filters.recipient"
                                class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 shadow-sm focus:border-slate-400 focus:outline-none focus:ring-2 focus:ring-slate-200">
                            @foreach ($page['context']['tabs'] ?? [] as $groupKey => $label)
                                <option value="{{ $groupKey }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>

                    @if ($page['context']['group'] === 'kabkota')
                        <div class="flex flex-col gap-1">
                            <label class="text-sm font-medium text-slate-700">Kab/Kota</label>
                            <select wire:model="filters.kabupaten"
                                    class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 shadow-sm focus:border-slate-400 focus:outline-none focus:ring-2 focus:ring-slate-200">
                                <option value="all">Semua Kab/Kota</option>
                                @foreach ($page['context']['kota_options'] ?? [] as $kotaId => $kotaLabel)
                                    <option value="{{ $kotaId }}">{{ $kotaLabel }}</option>
                                @endforeach
                            </select>
                        </div>
                    @endif
                @endif

                <button type="submit"
                        class="inline-flex items-center justify-center rounded-lg px-4 py-2 text-sm font-medium text-white shadow-sm transition hover:opacity-90"
                        style="background-color: var(--brand-primary)">
                    Terapkan
                </button>
            </form>
        </div>

        <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
            <h2 class="text-sm font-semibold text-slate-900">{{ $page['context']['instansi_label'] }}</h2>
            <p class="mt-1 text-lg font-semibold text-slate-900">Rp {{ number_format($page['summary']['nominal'], 2) }}</p>
            <p class="text-xs text-slate-500">{{ $page['summary']['unit'] }} transaksi</p>
        </div>

        <section data-tab="kategori" class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
            <h3 class="mb-3 text-sm font-semibold text-slate-900">Kategori Kendaraan</h3>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200">
                    <thead class="bg-slate-50">
                        <tr>
                            <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">Kategori Kendaraan</th>
                            <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">Unit</th>
                            @foreach ($page['kategori']['columns'] ?? [] as $col)
                                <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">{{ $col['label'] }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($page['kategori']['rows'] ?? [] as $row)
                            <tr class="hover:bg-slate-50">
                                <td class="px-4 py-3 text-sm font-medium text-slate-800">{{ $row['label'] }}</td>
                                <td class="px-4 py-3 text-sm text-slate-700">{{ $row['unit'] }}</td>
                                @foreach ($page['kategori']['columns'] ?? [] as $col)
                                    <td class="px-4 py-3 text-sm text-slate-700">{{ number_format($row['values'][$col['key']] ?? 0, 2) }}</td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <a href="{{ route('master.samsat.slip-deposit.export', ['jenis' => 'kategori', 'startDate' => $filters['startDate'], 'endDate' => $filters['endDate'], 'recipient' => $filters['recipient'], 'kabupaten' => $filters['kabupaten']]) }}"
               class="mt-4 inline-flex items-center justify-center rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 shadow-sm transition hover:bg-slate-50">
                Export CSV
            </a>
        </section>

        <section data-tab="asal" class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
            <h3 class="mb-3 text-sm font-semibold text-slate-900">Asal</h3>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200">
                    <thead class="bg-slate-50">
                        <tr>
                            <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">Asal</th>
                            @foreach ($page['asal']['columns'] ?? [] as $col)
                                <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">{{ $col['label'] }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($page['asal']['rows'] ?? [] as $row)
                            <tr class="hover:bg-slate-50">
                                <td class="px-4 py-3 text-sm font-medium text-slate-800">{{ $row['label'] }}</td>
                                @foreach ($page['asal']['columns'] ?? [] as $col)
                                    <td class="px-4 py-3 text-sm text-slate-700">{{ number_format($row['values'][$col['key']] ?? 0, 2) }}</td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <a href="{{ route('master.samsat.slip-deposit.export', ['jenis' => 'asal', 'startDate' => $filters['startDate'], 'endDate' => $filters['endDate'], 'recipient' => $filters['recipient'], 'kabupaten' => $filters['kabupaten']]) }}"
               class="mt-4 inline-flex items-center justify-center rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 shadow-sm transition hover:bg-slate-50">
                Export CSV
            </a>
        </section>
    @endif
</div>
