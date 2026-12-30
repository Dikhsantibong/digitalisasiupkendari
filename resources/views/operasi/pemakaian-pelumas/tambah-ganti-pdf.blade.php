<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>{{ $title }} - {{ $unit->name }}</title>
    <style>
        @page { size: A4 {{ $orientation ?? 'portrait' }}; margin: 10mm 8mm; }
        body { font-family: Arial, Helvetica, sans-serif; font-size: 8px; color: #000; margin: 0; }
        table { border-collapse: collapse; width: 100%; }
        .title { text-align: center; font-family: 'Courier New', monospace; font-weight: bold; font-size: 12.5px; line-height: 1.45; margin: 4px 0 6px; }
        .unit { font-family: 'Courier New', monospace; font-weight: bold; font-size: 9px; margin-bottom: 2px; }
        .sheet { margin-bottom: 10px; }
        .sheet th, .sheet td { border: 0.6px solid #000; padding: 1.5px 2.5px; }
        .sheet th { font-family: 'Courier New', monospace; font-size: 7.2px; text-align: center; }
        .sheet th.k { text-align: left; width: 70px; white-space: nowrap; }
        .sheet th.lub { background: #e0f2fe; font-size: 7.8px; }
        .sheet th.lub-alt { background: #d1fae5; font-size: 7.8px; }
        .sheet th.sub, .sheet td.sub { background: #f1f5f9; font-weight: bold; }
        .sheet td { text-align: right; font-size: 7.2px; }
        .sheet td.d { text-align: center; font-weight: bold; }
        .sheet td.sum { font-weight: bold; background: #e2e8f0; }
        .sheet tr.jmh td { font-weight: bold; border-top: 1.2px solid #000; background: #f1f5f9; }
        .sheet .blk-start { border-left: 1.4px solid #000 !important; }
        .sheet.dense th, .sheet.dense td { font-size: 6.2px; padding: 1.2px 1.5px; }
        .recap { width: 55%; margin-top: 8px; }
        .recap th, .recap td { border: 0.6px solid #000; padding: 2.5px 5px; font-size: 8px; }
        .recap th { background: #163a5f; color: #ffffff; text-align: left; }
        .recap td.r { text-align: right; }
    </style>
</head>
<body>
    @include('operasi.partials.kop-pengusahaan', ['unit' => $unit])

    @php
        $fmt = fn (float $value): string => $value == 0.0 ? '0' : rtrim(rtrim(number_format($value, 2, ',', '.'), '0'), ',');
        $showSubtotal = count($blocks) > 1;
        $singleChunk = count($chunks) === 1;
    @endphp

    <div class="title">{{ $title }}<br>BULAN {{ strtoupper($period_label) }}</div>
    <div class="unit">{{ strtoupper($unit->name) }}</div>

    @forelse ($chunks as $chunk)
        @php
            $chunkColCount = 0;
            $chunkBlocks = [];
            foreach ($chunk as $block) {
                $blockMachines = collect($block['groups'])->flatMap(fn (array $group): array => $group['machines'])->values()->all();
                $chunkBlocks[] = ['block' => $block, 'machines' => $blockMachines];
                $chunkColCount += count($blockMachines) + ($showSubtotal ? 1 : 0);
            }
        @endphp
        <table class="sheet{{ $chunkColCount > 14 ? ' dense' : '' }}">
            <thead>
                <tr>
                    <th class="k">JENIS PELUMAS</th>
                    @foreach ($chunkBlocks as $idx => $entry)
                        <th class="{{ $idx % 2 === 0 ? 'lub' : 'lub-alt' }} blk-start" colspan="{{ count($entry['machines']) + ($showSubtotal ? 1 : 0) }}">
                            {{ strtoupper($entry['block']['name']) }} ({{ strtoupper($entry['block']['unit_label']) }})
                        </th>
                    @endforeach
                    @if ($singleChunk)
                        <th rowspan="6" class="blk-start" style="width: {{ $showSubtotal ? '7%' : '10%' }};">TOTAL</th>
                    @endif
                </tr>
                <tr>
                    <th class="k">MERK</th>
                    @foreach ($chunkBlocks as $entry)
                        @foreach ($entry['block']['groups'] as $gIdx => $group)
                            <th class="{{ $gIdx === 0 ? 'blk-start' : '' }}" colspan="{{ count($group['machines']) }}">{{ implode(' ', str_split($group['merk'])) }}</th>
                        @endforeach
                        @if ($showSubtotal)
                            <th rowspan="5" class="sub">SUBTOTAL</th>
                        @endif
                    @endforeach
                </tr>
                <tr>
                    <th class="k">TYPE</th>
                    @foreach ($chunkBlocks as $entry)
                        @foreach ($entry['machines'] as $mIdx => $machine)
                            <th class="{{ $mIdx === 0 ? 'blk-start' : '' }}">{{ $machine['type'] ?: '-' }}</th>
                        @endforeach
                    @endforeach
                </tr>
                <tr>
                    <th class="k">NO. SERI</th>
                    @foreach ($chunkBlocks as $entry)
                        @foreach ($entry['machines'] as $mIdx => $machine)
                            <th class="{{ $mIdx === 0 ? 'blk-start' : '' }}">{{ $machine['serial_number'] ?: '-' }}</th>
                        @endforeach
                    @endforeach
                </tr>
                <tr>
                    <th class="k">UNIT</th>
                    @foreach ($chunkBlocks as $entry)
                        @foreach ($entry['machines'] as $mIdx => $machine)
                            <th class="{{ $mIdx === 0 ? 'blk-start' : '' }}">{{ $machine['name'] }}</th>
                        @endforeach
                    @endforeach
                </tr>
                <tr>
                    <th class="k">NO. UNIT</th>
                    @foreach ($chunkBlocks as $entry)
                        @foreach ($entry['machines'] as $mIdx => $machine)
                            <th class="{{ $mIdx === 0 ? 'blk-start' : '' }}">{{ $mIdx + 1 }}</th>
                        @endforeach
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @for ($day = 1; $day <= $days_in_month; $day++)
                    @php $rowTotal = 0.0; @endphp
                    <tr>
                        <td class="d">{{ $day }}</td>
                        @foreach ($chunkBlocks as $entry)
                            @php $blockDaySum = 0.0; @endphp
                            @foreach ($entry['machines'] as $mIdx => $machine)
                                @php
                                    $val = (float) ($readings[$keyOf($entry['block']['id'], $machine['id'])][$day] ?? 0);
                                    $blockDaySum += $val;
                                    $rowTotal += $val;
                                @endphp
                                <td class="{{ $mIdx === 0 ? 'blk-start' : '' }}">{{ $fmt($val) }}</td>
                            @endforeach
                            @if ($showSubtotal)
                                <td class="sub">{{ $fmt($blockDaySum) }}</td>
                            @endif
                        @endforeach
                        @if ($singleChunk)
                            <td class="sum blk-start">{{ $fmt($rowTotal) }}</td>
                        @endif
                    </tr>
                @endfor
                <tr class="jmh">
                    <td class="d">JMH</td>
                    @foreach ($chunkBlocks as $entry)
                        @foreach ($entry['machines'] as $mIdx => $machine)
                            <td class="{{ $mIdx === 0 ? 'blk-start' : '' }}">{{ $fmt((float) array_sum($readings[$keyOf($entry['block']['id'], $machine['id'])] ?? [])) }}</td>
                        @endforeach
                        @if ($showSubtotal)
                            <td class="sub">{{ $fmt((float) ($totals_by_lubricant[$entry['block']['id']] ?? 0)) }}</td>
                        @endif
                    @endforeach
                    @if ($singleChunk)
                        <td class="sum blk-start">{{ $fmt((float) $grand_total) }}</td>
                    @endif
                </tr>
            </tbody>
        </table>
    @empty
        <p style="text-align: center; padding: 20px;">Belum ada mesin atau jenis pelumas untuk unit ini.</p>
    @endforelse

    @if ($showSubtotal)
        <table class="recap">
            <thead>
                <tr>
                    <th>Jenis Pelumas</th>
                    <th style="text-align: right;">Total Pemakaian</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($blocks as $block)
                    <tr>
                        <td>{{ $block['name'] }}</td>
                        <td class="r">{{ $fmt((float) ($totals_by_lubricant[$block['id']] ?? 0)) }} {{ $block['unit_label'] }}</td>
                    </tr>
                @endforeach
                <tr>
                    <th>Total Keseluruhan</th>
                    <th style="text-align: right;">{{ $fmt((float) $grand_total) }}</th>
                </tr>
            </tbody>
        </table>
    @endif
</body>
</html>
