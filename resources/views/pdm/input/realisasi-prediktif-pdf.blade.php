@php
    /**
     * PDF (A4 landscape) Input PdM "Realisasi Pemeliharaan Prediktif Bulanan".
     *
     * @var \App\Models\Unit $unit
     * @var string $periodLabel
     * @var list<array{day: int, dow: string, is_red: bool}> $days
     * @var list<array<string, mixed>> $rows
     * @var array<string, string> $meta
     */
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Realisasi Pemeliharaan Prediktif Bulanan - {{ $unit->name }} - {{ $periodLabel }}</title>
    @include('pdm.input.partials.styles')
    <style>
        @page { size: A4 landscape; margin: 10mm 8mm 16mm 8mm; }
        table.grid td.day, table.grid th.day { padding: 1px 0; text-align: center; font-size: 6.2px; }
        .red { background: #ff0000 !important; }
        .cell-r { background: #bfdbfe !important; color: #1e3a8a !important; font-weight: bold; font-size: 7px; }
        .cell-rl { background: #bbf7d0 !important; color: #14532d !important; font-weight: bold; font-size: 7px; }
        .st-r { background: #00b0f0; font-weight: bold; text-align: center; font-size: 6px; }
        .st-rl { background: #92d050; font-weight: bold; text-align: center; font-size: 6px; }
        .doc { border-collapse: collapse; font-size: 7.5px; }
        .doc td { padding: 1px 4px; }
    </style>
</head>
<body>
    @include('pdm.input.partials.kop', \App\Support\PdmInputKop::for('realisasi-prediktif', $unit->name))

    <table style="width: 100%; border-collapse: collapse; margin-bottom: 4px;">
        <tr>
            <td class="b" style="font-size: 8px; font-weight: bold;">SENTRAL {{ strtoupper($meta['sentral']) }}</td>
            <td style="width: 180px;">
                <table class="doc">
                    <tr><td>No. Dokumen</td><td>: {{ $meta['doc_number'] }}</td></tr>
                    <tr><td>Revisi</td><td>: {{ $meta['revision'] }}</td></tr>
                    <tr><td>Tanggal</td><td>: {{ $meta['effective_date'] }}</td></tr>
                </table>
            </td>
        </tr>
    </table>

    @php
        $dayCount = max(1, count($days));
        $dayBudget = 54.0;
        $eachDay = round($dayBudget / $dayCount, 3);
        $dayAcc = 0.0;
    @endphp
    <table class="grid grid-fixed">
        <colgroup>
            <col style="width: 2.5%;">
            <col style="width: 12.5%;">
            <col style="width: 9.5%;">
            <col style="width: 5.5%;">
            @foreach($days as $day)
                @php
                    $dw = $loop->last ? round($dayBudget - $dayAcc, 3) : $eachDay;
                    $dayAcc += $dw;
                @endphp
                <col style="width: {{ $dw }}%;">
            @endforeach
            <col style="width: 4%;">
            <col style="width: 3.8%;">
            <col style="width: 4.1%;">
            <col style="width: 4.1%;">
        </colgroup>
        <thead>
            <tr>
                <th rowspan="2">NO</th>
                <th rowspan="2">URAIAN</th>
                <th rowspan="2">MESIN / TIPE / S.N</th>
                <th rowspan="2">STATUS</th>
                <th colspan="{{ count($days) }}">{{ strtoupper($periodLabel) }}</th>
                <th rowspan="2">DURASI</th>
                <th rowspan="2">TARGET</th>
                <th rowspan="2">REALISASI</th>
                <th rowspan="2">A. KINERJA</th>
            </tr>
            <tr>
                @foreach($days as $day)
                    <th class="day {{ $day['is_red'] ? 'red' : '' }}">{{ $day['day'] }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @foreach($rows as $row)
                <tr>
                    <td class="c pair-top">{{ $loop->iteration }}</td>
                    <td class="pair-top" style="font-weight: bold;">{{ $row['uraian'] }}</td>
                    <td class="c pair-top" style="font-weight: bold;">{{ $row['mesin'] }}</td>
                    <td class="st-r">RENCANA</td>
                    @foreach($days as $day)
                        @php $isPlanned = in_array($day['day'], $row['rencana'], true); @endphp
                        <td class="day {{ $isPlanned ? 'cell-r' : ($day['is_red'] ? 'red' : '') }}">{{ $isPlanned ? '1' : '' }}</td>
                    @endforeach
                    <td class="c pair-top">{{ $row['durasi'] !== null ? rtrim(rtrim(number_format($row['durasi'], 2, ',', '.'), '0'), ',') : '' }}</td>
                    <td class="c pair-top">{{ $row['target'] }}</td>
                    <td class="c pair-top">{{ $row['realisasi_count'] }}</td>
                    <td class="c pair-top">{{ $row['kinerja'] }}</td>
                </tr>
                <tr>
                    <td class="c pair-bot"></td>
                    <td class="pair-bot"></td>
                    <td class="c pair-bot"></td>
                    <td class="st-rl">REAL</td>
                    @foreach($days as $day)
                        @php $isReal = in_array($day['day'], $row['realisasi'], true); @endphp
                        <td class="day {{ $isReal ? 'cell-rl' : ($day['is_red'] ? 'red' : '') }}">{{ $isReal ? '1' : '' }}</td>
                    @endforeach
                    <td class="c pair-bot"></td>
                    <td class="c pair-bot"></td>
                    <td class="c pair-bot"></td>
                    <td class="c pair-bot"></td>
                </tr>
            @endforeach
        </tbody>
    </table>
</body>
</html>
