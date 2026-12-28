<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>{{ $heading }} - {{ $unit->name }}</title>
    <style>
        @page { size: A4 portrait; margin: 10mm 8mm; }
        body { font-family: Arial, Helvetica, sans-serif; font-size: 8px; color: #000; margin: 0; }
        table { border-collapse: collapse; width: 100%; }
        .doc-info { font-size: 8.5px; line-height: 1.4; }
        .title { text-align: center; font-family: 'Courier New', monospace; font-weight: bold; font-size: 12.5px; line-height: 1.45; margin: 4px 0 6px; }
        .unit { font-family: 'Courier New', monospace; font-weight: bold; font-size: 9px; margin-bottom: 2px; }
        .sheet th, .sheet td { border: 0.6px solid #000; padding: 1.5px 2.5px; }
        .sheet th { font-family: 'Courier New', monospace; font-size: 7.5px; text-align: center; }
        .sheet th.k { text-align: left; width: 8%; }
        .sheet td { text-align: right; font-size: 8px; }
        .sheet td.d { text-align: center; font-weight: bold; }
        .sheet td.sum, .sheet th.sum { font-weight: bold; }
        .sheet td.neg { color: #b42318; }
        .sheet tr.jmh td { font-weight: bold; border-top: 1.2px solid #000; }
    </style>
</head>
<body>
    <table>
        <tr>
            <td style="width: 72%; vertical-align: top;">@include('operasi.partials.kop-pengusahaan', ['unit' => $unit])</td>
            <td style="vertical-align: top;" class="doc-info">No. Dok.: LK.02.04.46.0902<br>Revisi &nbsp;&nbsp;:<br>Tanggal : 01 – 03 – 05</td>
        </tr>
    </table>
    @php
        $fmt = fn (float $value): string => $value == 0.0 ? '-' : ($value < 0 ? '('.number_format(abs($value), 0, ',', '.').')' : number_format($value, 0, ',', '.'));
        $roman = fn (int $number): string => str_repeat('X', intdiv($number, 10)).['', 'I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX'][$number % 10];
        // The columns in print order: the mesin of a merk, then its JUMLAH.
        $columns = [];
        $no = 0;
        foreach ($groups as $index => $group) {
            foreach ($group['machines'] as $machine) {
                $columns[] = ['group' => $index, 'machine' => $machine, 'no' => ++$no];
            }
            $columns[] = ['group' => $index, 'machine' => null, 'no' => $roman($index + 1)];
        }
        // More columns than fit on the page go on in a next table; the TOTAL KWH is in the last one.
        $parts = \App\Support\PrintColumns::split($columns, 15);
    @endphp

    @foreach ($parts as $part)
    @php
        $isLast = $loop->last;
        $machines = array_values(array_filter(array_column($part, 'machine')));
        $numbers = array_filter(array_column($part, 'no'), 'is_int');
    @endphp
    <div class="title"@if (! $loop->first) style="page-break-before: always;"@endif>{{ $heading }}<br>BULAN {{ strtoupper($period_label) }}</div>
    <div class="unit">{{ strtoupper($unit->name) }}@if (count($parts) > 1 && $numbers !== []) &mdash; NO. UNIT {{ min($numbers) }} S.D. {{ max($numbers) }} DARI {{ $no }}@endif</div>

    <table class="sheet">
        <thead>
            <tr>
                <th class="k">MERK</th>
                @foreach (collect($part)->groupBy('group') as $index => $ofGroup)
                    @php $span = $ofGroup->whereNotNull('machine')->count(); @endphp
                    @if ($span > 0)
                        <th colspan="{{ $span }}">{{ implode(' ', str_split($groups[$index]['merk'])) }}</th>
                    @endif
                    @if ($span < $ofGroup->count())
                        <th rowspan="4" class="sum">JUMLAH<br>{{ $groups[$index]['merk'] }}</th>
                    @endif
                @endforeach
                @if ($isLast)
                    <th rowspan="5" class="sum" style="width: 10%;">TOTAL KWH<br>{{ strtoupper($unit->name) }}</th>
                @endif
            </tr>
            <tr>
                <th class="k">TYPE</th>
                @foreach ($machines as $machine)
                    <th>{{ $machine['type'] ?: '-' }}</th>
                @endforeach
            </tr>
            <tr>
                <th class="k">NO. SERI</th>
                @foreach ($machines as $machine)
                    <th>{{ $machine['serial_number'] ?: '-' }}</th>
                @endforeach
            </tr>
            <tr>
                <th class="k">UNIT</th>
                @foreach ($machines as $machine)
                    <th>{{ $machine['name'] }}</th>
                @endforeach
            </tr>
            <tr>
                <th class="k">NO. UNIT</th>
                @foreach ($part as $column)
                    <th class="{{ $column['machine'] === null ? 'sum' : '' }}">{{ $column['no'] }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @for ($day = 1; $day <= $days_in_month; $day++)
                <tr>
                    <td class="d">{{ $day }}</td>
                    @foreach ($part as $column)
                        @if ($column['machine'] === null)
                            <td class="sum">{{ $fmt($groups[$column['group']]['totals_by_day'][$day]) }}</td>
                        @else
                            @php $value = (float) ($values[$column['machine']['id']][$day] ?? 0); @endphp
                            <td class="{{ $value < 0 ? 'neg' : '' }}">{{ $fmt($value) }}</td>
                        @endif
                    @endforeach
                    @if ($isLast)
                        <td class="sum">{{ number_format($totals_by_day[$day], 1, ',', '.') }}</td>
                    @endif
                </tr>
            @endfor
            <tr class="jmh">
                <td class="d">JMH</td>
                @foreach ($part as $column)
                    <td>{{ $fmt($column['machine'] === null ? $groups[$column['group']]['total'] : ($totals_by_machine[$column['machine']['id']] ?? 0)) }}</td>
                @endforeach
                @if ($isLast)
                    <td>{{ number_format($grand_total, 1, ',', '.') }}</td>
                @endif
            </tr>
        </tbody>
    </table>
    @endforeach
</body>
</html>
