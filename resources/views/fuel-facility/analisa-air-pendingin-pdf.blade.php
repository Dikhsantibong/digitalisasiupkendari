@php
    $fields = array_keys(\App\Models\FuelFacilityCoolingWaterAnalysis::FIELDS);
    $show = function ($value) {
        if ($value === null || $value === '') {
            return '';
        }

        return rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.');
    };
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Form Analisa Air Pendingin — {{ $unit->name }} — {{ $periodLabel }}</title>
    <style>
        @page { size: A4 portrait; margin: 10mm 10mm 10mm 10mm; }
        * { box-sizing: border-box; }
        body { font-family: 'DejaVu Sans', Arial, Helvetica, sans-serif; font-size: 8px; color: #000; margin: 0; }
        .title { text-align: center; font-weight: bold; font-size: 10.5px; line-height: 1.45; margin-bottom: 8px; }
        table.form { width: 100%; border-collapse: collapse; table-layout: fixed; }
        table.form th, table.form td { border: 1px solid #000; padding: 2.5px 2px; text-align: center; vertical-align: middle; }
        th.date { background: #6aa84f; color: #000; font-weight: bold; }
        th.group { background: #00b0f0; color: #000; font-weight: bold; }
        th.sub { background: #6aa84f; font-weight: normal; }
        th.unit { background: #00b0f0; font-weight: normal; }
        td.date { background: #6aa84f; }
        td.cell { background: #ffff00; }
        tr.avg td { font-weight: bold; background: #fde68a; }
        .note { margin-top: 6px; font-size: 8px; }
    </style>
</head>
<body>
    <div class="title">
        FORM ANALISA AIR PENDINGIN {{ mb_strtoupper($unit->name) }}<br>
        MAKE UP/RAW WATER<br>
        PERIODE {{ $periodLabel }}
    </div>

    <table class="form">
        <colgroup>
            <col style="width: 12%">
            @foreach ($fields as $field)
                <col style="width: 9%">
            @endforeach
            <col style="width: 16%">
        </colgroup>
        <thead>
            <tr>
                <th class="date" rowspan="3">TANGGAL</th>
                <th class="group" colspan="4">RAW WATER</th>
                <th class="group" colspan="4">MAKEUP</th>
                <th class="date" rowspan="3">KETERANGAN</th>
            </tr>
            <tr>
                @for ($i = 0; $i < 2; $i++)
                    <th class="sub"></th>
                    <th class="sub">TDS</th>
                    <th class="sub">Conductivity</th>
                    <th class="sub"></th>
                @endfor
            </tr>
            <tr>
                @for ($i = 0; $i < 2; $i++)
                    <th class="unit">PH</th>
                    <th class="unit">ppm</th>
                    <th class="unit">&micro;s/cm</th>
                    <th class="unit">CACO<sub>3</sub> (mg/l)</th>
                @endfor
            </tr>
        </thead>
        <tbody>
            @for ($day = 1; $day <= $days; $day++)
                @php $row = $readings[$day] ?? []; @endphp
                <tr>
                    <td class="date">{{ sprintf('%02d/%02d/%04d', $day, $month, $year) }}</td>
                    @foreach ($fields as $field)
                        <td class="cell">{{ str_ends_with($field, 'caco3') && ! isset($row[$field]) ? '-' : $show($row[$field] ?? null) }}</td>
                    @endforeach
                    <td class="cell" style="text-align: left;">{{ $row['keterangan'] ?? '' }}</td>
                </tr>
            @endfor
            <tr class="avg">
                <td>RATA-RATA</td>
                @foreach ($fields as $field)
                    <td>{{ $show($averages[$field] ?? null) }}</td>
                @endforeach
                <td></td>
            </tr>
        </tbody>
    </table>

    @if (filled($catatan))
        <div class="note"><b>Catatan:</b> {{ $catatan }}</div>
    @endif
</body>
</html>
