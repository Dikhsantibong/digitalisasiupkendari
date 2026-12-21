{{-- Rencana & Realisasi (FMKD-314-10.3.1-A1): one page per sheet, the layout of pages/pengusahaan/har/rencana-realisasi. --}}
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Rencana &amp; Realisasi Pemeliharaan</title>
    <style>
@include('har.pengusahaan.styles')
        .sheet th, .sheet td { padding: 2px 1px; }
        .sheet td { text-align: center; height: 11px; }
        .sheet .label { padding: 2px 4px; }
        .red { background-color: #ff0000 !important; }
        .green { background-color: #92d050; }
        .note { font-weight: bold; text-transform: uppercase; }
    </style>
</head>
<body>
@foreach ($sheets as $sheet)
    @php
        $isHar = $sheet['scope'] === 'har';
        $plan = $sheet['plan'];
        $value = fn (array $row, string $from, string $field, array $day): string => (string) (((array) $row[$from][$field])[(string) $day['day']] ?? '');
    @endphp
    <div data-sheet="{{ $sheet['name'] }}">
        @include('har.pengusahaan.kop', ['title' => $sheet['title'], 'bar' => $sheet['colour']])
        <table class="sheet">
            <thead>
                <tr>
                    <th rowspan="2" class="label" style="width: {{ $isHar ? '13%' : '11%' }};">{{ $isHar ? 'MESIN / TIPE / S.N' : 'MESIN' }}</th>
                    @if ($isHar)
                        <th class="label" style="width: 6%;">{{ $monthName }}</th>
                    @endif
                    <th colspan="{{ count($days) }}">{{ $sheet['heading'] }}</th>
                    @if ($isHar)
                        <th rowspan="2" style="width: 6%;">JAM OPERASI</th>
                    @endif
                    <th rowspan="2" style="width: {{ $isHar ? '11%' : '15%' }};">KETERANGAN</th>
                </tr>
                <tr>
                    @if ($isHar)
                        <th>{{ $year }}</th>
                    @endif
                    @foreach ($days as $day)
                        <th class="{{ $day['is_red'] ? 'red' : '' }}">{{ $day['day'] }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @forelse ($sheet['rows'] as $row)
                    @php $note = trim($row[$plan]['status_note']); @endphp
                    @if ($isHar)
                        <tr>
                            <td class="label bold">{{ $row['name'] }}{{ $row['type'] ? ' / '.$row['type'] : '' }}</td>
                            <td class="label">RENC</td>
                            @foreach ($days as $day)
                                <td class="bold {{ $day['is_red'] ? 'red' : '' }}">{{ $value($row, 'rencana', 'days', $day) }}</td>
                            @endforeach
                            <td rowspan="3">{{ $row[$plan]['jam_operasi'] ?: '-' }}</td>
                            <td rowspan="3" style="text-transform: uppercase;">{{ $row[$plan]['keterangan'] }}</td>
                        </tr>
                        <tr>
                            <td class="label bold">{{ $row['serial_number'] ? 's.n. '.$row['serial_number'] : '' }}</td>
                            <td class="label {{ $plan === 'realisasi' ? 'green' : '' }}">REAL</td>
                            @foreach ($days as $day)
                                <td class="bold {{ $day['is_red'] ? 'red' : '' }}">{{ $value($row, 'realisasi', 'days', $day) }}</td>
                            @endforeach
                        </tr>
                        <tr>
                            <td class="label bold">WAKTU</td>
                            <td class="label">DURASI</td>
                            @if ($note !== '')
                                <td colspan="{{ count($days) }}" class="note">{{ $note }}</td>
                            @else
                                @foreach ($days as $day)
                                    <td class="{{ $day['is_red'] ? 'red' : '' }}">{{ $value($row, 'realisasi', 'durasi', $day) }}</td>
                                @endforeach
                            @endif
                        </tr>
                    @else
                        <tr>
                            <td class="label bold" style="text-transform: uppercase;">{{ $row['name'] }}</td>
                            @if ($note !== '')
                                <td colspan="{{ count($days) }}" rowspan="2" class="note">{{ $note }}</td>
                            @else
                                @foreach ($days as $day)
                                    @php $on = $value($row, 'rencana', 'days', $day) !== ''; @endphp
                                    <td class="{{ ! $on && $day['is_red'] ? 'red' : '' }}" @if ($on) style="background-color: {{ $sheet['colour'] }};" @endif></td>
                                @endforeach
                            @endif
                            <td rowspan="2" style="text-transform: uppercase;">{{ $row[$plan]['keterangan'] }}</td>
                        </tr>
                        <tr>
                            <td class="label green">REALISASI</td>
                            @if ($note === '')
                                @foreach ($days as $day)
                                    @php $on = $value($row, 'realisasi', 'days', $day) !== ''; @endphp
                                    <td class="bold {{ $on ? 'green' : ($day['is_red'] ? 'red' : '') }}">{{ $on ? '✓' : '' }}</td>
                                @endforeach
                            @endif
                        </tr>
                    @endif
                @empty
                    <tr><td colspan="{{ count($days) + ($isHar ? 4 : 2) }}">Unit ini belum memiliki mesin aktif.</td></tr>
                @endforelse
            </tbody>
        </table>
        <div class="legend">
            @if ($isHar)
                <span class="bold">KET :</span> P0 = 8 - 24 JAM &nbsp; P1 = 125 JAM &nbsp; P2 = 250 JAM &nbsp; P3 = 500 JAM &nbsp; P4 = 1.500 JAM &nbsp; P5 = 3.000 JAM
            @else
                Baris mesin berwarna = RENCANA &nbsp;&nbsp; ✓ = REALISASI
            @endif
            &nbsp;&nbsp; Merah = Sabtu, Minggu &amp; Libur Nasional
        </div>
    </div>
    @if (! $loop->last)
        <div class="page-break"></div>
    @endif
@endforeach
</body>
</html>
