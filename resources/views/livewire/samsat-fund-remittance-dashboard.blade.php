<div>
    <nav>
        <button type="button" wire:click="setTab('ringkasan')">Ringkasan</button>
        <button type="button" wire:click="setTab('distribusi_provinsi')">Distribusi Provinsi</button>
        <button type="button" wire:click="setTab('distribusi_opsen')">Distribusi Opsen</button>
        <button type="button" wire:click="setTab('rincian_pelimpahan')">Rincian Pelimpahan</button>
    </nav>

    <form wire:submit.prevent="applyFilters">
        <input type="date" wire:model="filters.startDate">
        <input type="date" wire:model="filters.endDate">
        <button type="submit">Terapkan</button>
    </form>

    @if ($activeTab === 'ringkasan')
        <section data-tab="ringkasan">
            @foreach ($summary['boxes'] ?? [] as $box)
                <div>
                    <h3>{{ $box['label'] }}</h3>
                    <p>{{ number_format($box['nominal'], 2) }} ({{ $box['unit'] }} transaksi)</p>
                    <ul>
                        @foreach ($box['items'] as $item)
                            <li>{{ $item['label'] }}: {{ number_format($item['nominal'], 2) }}</li>
                        @endforeach
                    </ul>
                </div>
            @endforeach
            <a href="{{ route('master.samsat.fund-remittance.export', ['jenis' => 'summary', 'startDate' => $filters['startDate'], 'endDate' => $filters['endDate']]) }}">Export CSV</a>
        </section>
    @elseif ($activeTab === 'distribusi_provinsi')
        <section data-tab="distribusi_provinsi">
            <table>
                <thead>
                    <tr>
                        <th>Kab/Kota</th>
                        @foreach ($distribusiProvinsi['columns'] ?? [] as $col)
                            <th>{{ $col['label'] }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach ($distribusiProvinsi['rows'] ?? [] as $row)
                        <tr>
                            <td>{{ $row['label'] }}</td>
                            @foreach ($distribusiProvinsi['columns'] ?? [] as $col)
                                <td>{{ number_format($row['values'][$col['key']] ?? 0, 2) }}</td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <a href="{{ route('master.samsat.fund-remittance.export', ['jenis' => 'distribusi-provinsi', 'startDate' => $filters['startDate'], 'endDate' => $filters['endDate']]) }}">Export CSV</a>
        </section>
    @elseif ($activeTab === 'distribusi_opsen')
        <section data-tab="distribusi_opsen">
            <table>
                <thead>
                    <tr>
                        <th>Asal</th>
                        @foreach ($distribusiOpsen['columns'] ?? [] as $col)
                            <th>{{ $col['label'] }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach ($distribusiOpsen['rows'] ?? [] as $row)
                        <tr>
                            <td>{{ $row['label'] }}</td>
                            @foreach ($distribusiOpsen['columns'] ?? [] as $col)
                                <td>{{ number_format($row['values'][$col['key']] ?? 0, 2) }}</td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <a href="{{ route('master.samsat.fund-remittance.export', ['jenis' => 'distribusi-opsen', 'startDate' => $filters['startDate'], 'endDate' => $filters['endDate']]) }}">Export CSV</a>
        </section>
    @else
        <section data-tab="rincian_pelimpahan">
            <table>
                <thead>
                    <tr>
                        <th>No. Rekening</th>
                        <th>Keterangan</th>
                        <th>Dana Tertampung</th>
                        <th>Nominal Pelimpahan</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rincianPelimpahan['rows'] ?? [] as $row)
                        <tr>
                            <td>{{ $row['no_rekening'] }}</td>
                            <td>{{ $row['keterangan'] }}</td>
                            <td>{{ $row['dana_tertampung'] !== null ? number_format($row['dana_tertampung'], 2) : '' }}</td>
                            <td>{{ $row['nominal_pelimpahan'] !== null ? number_format($row['nominal_pelimpahan'], 2) : '' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <p>Status: {{ strtoupper($rincianPelimpahan['status'] ?? '') }}</p>
            <a href="{{ route('master.samsat.fund-remittance.export', ['jenis' => 'rincian-pelimpahan', 'startDate' => $filters['startDate'], 'endDate' => $filters['endDate']]) }}">Export CSV</a>
        </section>
    @endif
</div>
