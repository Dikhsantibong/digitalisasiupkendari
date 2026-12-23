@php
    // Many measured values: smaller print, and less room for the words around them.
    $many = count($columns) > 8;
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>{{ end($heading) }}</title>
    <style>
        @page { size: A4 landscape; margin: 10mm; }
        * { box-sizing: border-box; }
        body { font-family: 'DejaVu Sans', Arial, sans-serif; font-size: 7pt; color: #000; margin: 0; }
        table { border-collapse: collapse; width: 100%; }
        .kop td { vertical-align: middle; padding: 0 2px 6px; }
        .kop .logo { width: 150px; }
        .kop .judul { text-align: center; font-weight: bold; font-size: 10pt; line-height: 1.5; }
        .periode { font-weight: bold; font-size: 8pt; margin-bottom: 4px; }
        .rekap th, .rekap td { border: 1px solid #000; padding: 2.5px 3px; vertical-align: middle; }
        .rekap th { background-color: #D9E1F2; text-align: center; font-size: {{ $many ? '5.2pt' : '6.5pt' }}; }
        .rekap tr { page-break-inside: avoid; }
        .rekap .tengah { text-align: center; }
        .rekap .no { width: 22px; text-align: center; }
        .rekap .tgl { width: {{ $many ? 58 : 74 }}px; }
        .rekap .unit { width: {{ $many ? 80 : 92 }}px; }
        .rekap .mesin { width: {{ $many ? 78 : 92 }}px; }
        .rekap .catatan { width: {{ $many ? 84 : 118 }}px; }
    </style>
</head>
<body>
    @include('up-kendari.project.kop')
    <div class="periode">{{ mb_strtoupper($period) }}</div>
    <table class="rekap">
        <thead>
            <tr>
                <th class="no">NO</th>
                <th class="tgl">TANGGAL</th>
                <th class="unit">UNIT/ PEMBANGKIT</th>
                <th class="mesin">ENGINE/ TITIK AMBIL DATA</th>
                @if ($points)
                    <th>TITIK</th>
                @endif
                @foreach ($columns as $column)
                    <th>{{ $column['label'] }}@if ($column['unit'] && $column['unit'] !== $column['label'])<br>{{ str_contains($column['unit'], '(') ? $column['unit'] : "({$column['unit']})" }}@endif</th>
                @endforeach
                <th class="catatan">STATUS</th>
                <th class="catatan">KETERANGAN</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($records as $record)
                @foreach ($record['lines'] as $line)
                    <tr>
                        @if ($loop->first)
                            @php $rowspan = count($record['lines']); @endphp
                            <td class="no" rowspan="{{ $rowspan }}">{{ $loop->parent->iteration }}</td>
                            <td rowspan="{{ $rowspan }}">{{ $record['date'] }}</td>
                            <td rowspan="{{ $rowspan }}">{{ $record['site'] }}</td>
                            <td rowspan="{{ $rowspan }}">{{ $record['engine'] }}</td>
                        @endif
                        @if ($points)
                            <td>{{ $line['label'] }}</td>
                        @endif
                        @foreach ($line['values'] as $value)
                            <td class="tengah">{{ $value }}</td>
                        @endforeach
                        @if ($loop->first)
                            <td rowspan="{{ $rowspan }}">{{ $record['status'] }}</td>
                            <td rowspan="{{ $rowspan }}">{!! nl2br(e($record['keterangan'])) !!}</td>
                        @endif
                    </tr>
                @endforeach
            @endforeach
        </tbody>
    </table>
</body>
</html>
