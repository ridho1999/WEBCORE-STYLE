<div class="space-y-4">
    <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
        <nav class="flex flex-wrap gap-1 border-b border-slate-200 pb-3">
            @foreach ([
                'ringkasan' => 'Ringkasan',
                'distribusi_provinsi' => 'Distribusi Provinsi',
                'distribusi_opsen' => 'Distribusi Opsen',
                'rincian_pelimpahan' => 'Rincian Pelimpahan',
            ] as $tabKey => $tabLabel)
                <button type="button" wire:click="setTab('{{ $tabKey }}')"
                        class="rounded-lg px-3 py-1.5 text-sm font-medium transition
                               {{ $activeTab === $tabKey ? 'text-white' : 'text-slate-600 hover:bg-slate-50' }}"
                        @if ($activeTab === $tabKey) style="background-color: var(--brand-primary)" @endif>
                    {{ $tabLabel }}
                </button>
            @endforeach
        </nav>

        <form wire:submit.prevent="applyFilters" class="mt-4 flex flex-wrap items-end gap-3">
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
            <button type="submit"
                    class="inline-flex items-center justify-center rounded-lg px-4 py-2 text-sm font-medium text-white shadow-sm transition hover:opacity-90"
                    style="background-color: var(--brand-primary)">
                Terapkan
            </button>
        </form>
    </div>

    @if ($activeTab === 'ringkasan')
        <section data-tab="ringkasan" class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            @foreach ($summary['boxes'] ?? [] as $box)
                <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
                    <h3 class="text-sm font-semibold text-slate-900">{{ $box['label'] }}</h3>
                    <p class="mt-1 text-lg font-semibold text-slate-900">Rp {{ number_format($box['nominal'], 2) }}</p>
                    <p class="text-xs text-slate-500">{{ $box['unit'] }} transaksi</p>
                    <ul class="mt-3 space-y-1 border-t border-slate-100 pt-3 text-xs text-slate-600">
                        @foreach ($box['items'] as $item)
                            <li class="flex justify-between gap-2">
                                <span>{{ $item['label'] }}</span>
                                <span class="font-medium text-slate-800">{{ number_format($item['nominal'], 2) }}</span>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endforeach
            <div class="sm:col-span-2 lg:col-span-4">
                <a href="{{ route('master.samsat.fund-remittance.export', ['jenis' => 'summary', 'startDate' => $filters['startDate'], 'endDate' => $filters['endDate']]) }}"
                   class="inline-flex items-center justify-center rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 shadow-sm transition hover:bg-slate-50">
                    Export CSV
                </a>
            </div>
        </section>
    @elseif ($activeTab === 'distribusi_provinsi')
        <section data-tab="distribusi_provinsi" class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200">
                    <thead class="bg-slate-50">
                        <tr>
                            <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">Kab/Kota</th>
                            @foreach ($distribusiProvinsi['columns'] ?? [] as $col)
                                <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">{{ $col['label'] }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($distribusiProvinsi['rows'] ?? [] as $row)
                            <tr class="hover:bg-slate-50">
                                <td class="px-4 py-3 text-sm font-medium text-slate-800">{{ $row['label'] }}</td>
                                @foreach ($distribusiProvinsi['columns'] ?? [] as $col)
                                    <td class="px-4 py-3 text-sm text-slate-700">{{ number_format($row['values'][$col['key']] ?? 0, 2) }}</td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <a href="{{ route('master.samsat.fund-remittance.export', ['jenis' => 'distribusi-provinsi', 'startDate' => $filters['startDate'], 'endDate' => $filters['endDate']]) }}"
               class="mt-4 inline-flex items-center justify-center rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 shadow-sm transition hover:bg-slate-50">
                Export CSV
            </a>
        </section>
    @elseif ($activeTab === 'distribusi_opsen')
        <section data-tab="distribusi_opsen" class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200">
                    <thead class="bg-slate-50">
                        <tr>
                            <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">Asal</th>
                            @foreach ($distribusiOpsen['columns'] ?? [] as $col)
                                <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">{{ $col['label'] }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($distribusiOpsen['rows'] ?? [] as $row)
                            <tr class="hover:bg-slate-50">
                                <td class="px-4 py-3 text-sm font-medium text-slate-800">{{ $row['label'] }}</td>
                                @foreach ($distribusiOpsen['columns'] ?? [] as $col)
                                    <td class="px-4 py-3 text-sm text-slate-700">{{ number_format($row['values'][$col['key']] ?? 0, 2) }}</td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <a href="{{ route('master.samsat.fund-remittance.export', ['jenis' => 'distribusi-opsen', 'startDate' => $filters['startDate'], 'endDate' => $filters['endDate']]) }}"
               class="mt-4 inline-flex items-center justify-center rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 shadow-sm transition hover:bg-slate-50">
                Export CSV
            </a>
        </section>
    @else
        <section data-tab="rincian_pelimpahan" class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200">
                    <thead class="bg-slate-50">
                        <tr>
                            <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">No. Rekening</th>
                            <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">Keterangan</th>
                            <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">Dana Tertampung</th>
                            <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">Nominal Pelimpahan</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($rincianPelimpahan['rows'] ?? [] as $row)
                            <tr class="hover:bg-slate-50">
                                <td class="px-4 py-3 text-sm text-slate-700">{{ $row['no_rekening'] }}</td>
                                <td class="px-4 py-3 text-sm text-slate-700">{{ $row['keterangan'] }}</td>
                                <td class="px-4 py-3 text-sm text-slate-700">{{ $row['dana_tertampung'] !== null ? number_format($row['dana_tertampung'], 2) : '' }}</td>
                                <td class="px-4 py-3 text-sm text-slate-700">{{ $row['nominal_pelimpahan'] !== null ? number_format($row['nominal_pelimpahan'], 2) : '' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <p class="mt-4 text-sm text-slate-600">Status: <span class="font-semibold text-slate-900">{{ strtoupper($rincianPelimpahan['status'] ?? '') }}</span></p>
            <a href="{{ route('master.samsat.fund-remittance.export', ['jenis' => 'rincian-pelimpahan', 'startDate' => $filters['startDate'], 'endDate' => $filters['endDate']]) }}"
               class="mt-2 inline-flex items-center justify-center rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 shadow-sm transition hover:bg-slate-50">
                Export CSV
            </a>
        </section>
    @endif
</div>
