@php
    /**
     * PDF (A4 portrait, like the paper form) of the PdM input
     * "Laporan Permit to Work (PTW) Pembangkit".
     *
     * @var \App\Models\Unit $unit
     * @var string $periodLabel
     * @var list<array{id: int|null, no_urut: int, uraian: string, tanggal: string, status: string, eviden: string|null, eviden_url: string|null}> $rows
     * @var int $totalOpen
     * @var int $totalClose
     * @var int $totalEviden
     */
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Laporan PTW PdM Pembangkit - {{ $unit->name }} - {{ $periodLabel }}</title>
    @include('pdm.input.partials.styles')
    <style>
        @page { size: A4 portrait; margin: 10mm 12mm 16mm 12mm; }
        table.grid td { height: 13px; }
    </style>
</head>
<body>
    @include('pdm.input.partials.kop', \App\Support\PdmInputKop::for('permit-to-work', $unit->name))

    <div class="bar bar-orange">LAPORAN PTW PEMBANGKIT — {{ strtoupper($periodLabel) }}</div>
    <table class="grid grid-fixed th-orange">
        <thead>
            <tr>
                <th rowspan="2" style="width: 5%;">NO</th>
                <th rowspan="2" style="width: 48%;">URAIAN</th>
                <th rowspan="2" style="width: 13%;">TANGGAL</th>
                <th colspan="2">STATUS</th>
                <th rowspan="2" style="width: 16%;">EVIDEN FOTO</th>
            </tr>
            <tr>
                <th style="width: 9%;">OPEN</th>
                <th style="width: 9%;">CLOSE</th>
            </tr>
        </thead>
        <tbody>
            @foreach($rows as $row)
                @php
                    $filled = $row['id'] !== null;
                    $isOpen = $filled && $row['status'] === 'open';
                    $isClose = $filled && $row['status'] === 'close';
                @endphp
                <tr>
                    <td class="c">{{ $row['no_urut'] }}</td>
                    <td>{{ $row['uraian'] }}</td>
                    <td class="c">{{ $row['tanggal'] ? \Illuminate\Support\Carbon::parse($row['tanggal'])->format('d/m/Y') : '' }}</td>
                    <td class="c {{ $isOpen ? 'cell-check-warn' : '' }}">{{ $isOpen ? '✓' : '' }}</td>
                    <td class="c {{ $isClose ? 'cell-check-ok' : '' }}">{{ $isClose ? '✓' : '' }}</td>
                    <td class="c">
                        @if($row['eviden_url'])
                            <img src="{{ $row['eviden_url'] }}" alt="Eviden PTW {{ $row['no_urut'] }}" class="cell-photo">
                        @endif
                    </td>
                </tr>
            @endforeach
            <tr class="total">
                <td colspan="3" class="c">TOTAL</td>
                <td class="c">{{ $totalOpen }}</td>
                <td class="c">{{ $totalClose }}</td>
                <td class="c">{{ $totalEviden > 0 ? $totalEviden.' foto' : '' }}</td>
            </tr>
        </tbody>
    </table>
</body>
</html>
