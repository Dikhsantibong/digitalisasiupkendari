<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>{{ $title }} - {{ $unit->name }}</title>
    <style>
        @page { size: A4 portrait; margin: 10mm 10mm; }
        body { font-family: Arial, Helvetica, sans-serif; font-size: 8.5px; color: #000; margin: 0; }
        table { border-collapse: collapse; width: 100%; }
        .title { text-align: center; font-family: 'Courier New', monospace; font-weight: bold; font-size: 12.5px; line-height: 1.45; margin: 4px 0 6px; }
        .unit { font-family: 'Courier New', monospace; font-weight: bold; font-size: 9px; margin-bottom: 2px; }
        .sheet th, .sheet td { border: 0.6px solid #000; padding: 1.5px 3px; }
        .sheet th { font-family: 'Courier New', monospace; font-size: 8px; text-align: center; }
        .sheet th.k { text-align: left; width: 11%; }
        .sheet td { text-align: right; font-size: 8.5px; }
        .sheet td.d { text-align: center; font-weight: bold; }
        .sheet td.sum, .sheet th.sum { font-weight: bold; }
        .sheet td.neg { color: #b42318; }
        .sheet tr.jmh td { font-weight: bold; border-top: 1.2px solid #000; }
        .notes { margin-top: 6px; font-size: 8.5px; }
    </style>
</head>
<body>
    @include('operasi.partials.kop-pengusahaan', ['unit' => $unit])

    @php
        $allMachines = $machines;
        // More mesin than fit on the page go on in a next table; the TOTAL is in the last one.
        $parts = \App\Support\PrintColumns::split($machines, 12);
        $fmt = fn (float $value, bool $blank): string => $blank && $value == 0.0 ? '' : number_format($value, 2, ',', '.');
    @endphp

    @foreach ($parts as $machines)
    @php
        $isLast = $loop->last;
        $count = max(1, count($machines));
        $merkRuns = [];
        foreach ($machines as $machine) {
            $label = strtoupper(\App\Models\Machine::resolveMerk($machine['merk'] ?? null, (string) ($machine['name'] ?? ''))) ?: 'MESIN';
            $lastIdx = count($merkRuns) - 1;
            if ($lastIdx >= 0 && $merkRuns[$lastIdx]['merk'] === $label) {
                $merkRuns[$lastIdx]['span']++;
            } else {
                $merkRuns[] = ['merk' => $label, 'span' => 1];
            }
        }
    @endphp
    <div class="title"@if (! $loop->first) style="page-break-before: always;"@endif>{{ $title }}<br>BULAN {{ strtoupper($period_label) }}</div>
    <div class="unit">{{ strtoupper($unit->name) }}@include('operasi.partials.lanjutan-mesin', ['parts' => $parts, 'part' => $machines])</div>

    <table class="sheet">
        <thead>
            <tr>
                <th class="k">MESIN</th>
                @forelse ($merkRuns as $run)
                    <th colspan="{{ $run['span'] }}">{{ $run['merk'] }}</th>
                @empty
                    <th>-</th>
                @endforelse
                @if ($isLast)
                    <th rowspan="5" class="sum" style="width: 13%;">TOTAL</th>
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
                @foreach ($machines as $index => $machine)
                    <th>{{ $index + 1 }}</th>
                @endforeach
            </tr>
            <tr>
                <th class="k">TGL.</th>
                <th colspan="{{ $count + ($isLast ? 1 : 0) }}"></th>
            </tr>
        </thead>
        <tbody>
            @for ($day = 1; $day <= $days_in_month; $day++)
                @php $dayTotal = array_sum(array_map(fn (array $machine): float => (float) ($readings[$machine['id']][$day] ?? 0), $allMachines)); @endphp
                <tr>
                    <td class="d">{{ $day }}</td>
                    @foreach ($machines as $machine)
                        @php $value = (float) ($readings[$machine['id']][$day] ?? 0); @endphp
                        <td class="{{ $value < 0 ? 'neg' : '' }}">{{ $fmt($value, $blank_zero) }}</td>
                    @endforeach
                    @if ($isLast)
                        <td class="sum {{ $dayTotal < 0 ? 'neg' : '' }}">{{ number_format($dayTotal, 2, ',', '.') }}</td>
                    @endif
                </tr>
            @endfor
            <tr class="jmh">
                <td class="d">JMH</td>
                @foreach ($machines as $machine)
                    <td>{{ number_format($totals_by_machine[$machine['id']] ?? 0, 2, ',', '.') }}</td>
                @endforeach
                @if ($isLast)
                    <td>{{ number_format($grand_total, 2, ',', '.') }}</td>
                @endif
            </tr>
        </tbody>
    </table>
    @endforeach

    @if (filled($catatan ?? null))
        <div class="notes"><strong>Catatan:</strong><br>{!! nl2br(e($catatan)) !!}</div>
    @endif
</body>
</html>
