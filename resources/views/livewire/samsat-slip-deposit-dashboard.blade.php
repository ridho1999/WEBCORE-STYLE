<div>
    @if (($page['rc'] ?? 1) !== 0)
        <p data-state="unresolvable">{{ $page['rm'] ?? 'Akun ini tidak terhubung ke instansi penerima manapun.' }}</p>
    @else
        <form wire:submit.prevent="applyFilters">
            <input type="date" wire:model="filters.startDate">
            <input type="date" wire:model="filters.endDate">

            @if ($page['context']['full_access'])
                <select wire:model="filters.recipient">
                    @foreach ($page['context']['tabs'] ?? [] as $groupKey => $label)
                        <option value="{{ $groupKey }}">{{ $label }}</option>
                    @endforeach
                </select>

                @if ($page['context']['group'] === 'kabkota')
                    <select wire:model="filters.kabupaten">
                        <option value="all">Semua Kab/Kota</option>
                        @foreach ($page['context']['kota_options'] ?? [] as $kotaId => $kotaLabel)
                            <option value="{{ $kotaId }}">{{ $kotaLabel }}</option>
                        @endforeach
                    </select>
                @endif
            @endif

            <button type="submit">Terapkan</button>
        </form>

        <h2>{{ $page['context']['instansi_label'] }}</h2>
        <p>Total: {{ number_format($page['summary']['nominal'], 2) }} ({{ $page['summary']['unit'] }} transaksi)</p>

        <section data-tab="kategori">
            <table>
                <thead>
                    <tr>
                        <th>Kategori Kendaraan</th>
                        <th>Unit</th>
                        @foreach ($page['kategori']['columns'] ?? [] as $col)
                            <th>{{ $col['label'] }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach ($page['kategori']['rows'] ?? [] as $row)
                        <tr>
                            <td>{{ $row['label'] }}</td>
                            <td>{{ $row['unit'] }}</td>
                            @foreach ($page['kategori']['columns'] ?? [] as $col)
                                <td>{{ number_format($row['values'][$col['key']] ?? 0, 2) }}</td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <a href="{{ route('master.samsat.slip-deposit.export', ['jenis' => 'kategori', 'startDate' => $filters['startDate'], 'endDate' => $filters['endDate'], 'recipient' => $filters['recipient'], 'kabupaten' => $filters['kabupaten']]) }}">Export CSV</a>
        </section>

        <section data-tab="asal">
            <table>
                <thead>
                    <tr>
                        <th>Asal</th>
                        @foreach ($page['asal']['columns'] ?? [] as $col)
                            <th>{{ $col['label'] }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach ($page['asal']['rows'] ?? [] as $row)
                        <tr>
                            <td>{{ $row['label'] }}</td>
                            @foreach ($page['asal']['columns'] ?? [] as $col)
                                <td>{{ number_format($row['values'][$col['key']] ?? 0, 2) }}</td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <a href="{{ route('master.samsat.slip-deposit.export', ['jenis' => 'asal', 'startDate' => $filters['startDate'], 'endDate' => $filters['endDate'], 'recipient' => $filters['recipient'], 'kabupaten' => $filters['kabupaten']]) }}">Export CSV</a>
        </section>
    @endif
</div>
