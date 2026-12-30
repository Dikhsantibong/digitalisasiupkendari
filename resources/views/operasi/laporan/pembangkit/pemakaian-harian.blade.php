{{--
    REKAP PEMAKAIAN BAHAN BAKAR MINYAK / REKAP PEMAKAIAN PELUMAS
    (LaporanPembangkitPages::pemakaianBbm / pemakaianPelumas): per day, per
    jenis and mesin. Params: $unit, $title, $period_label, $blocks, $days,
    $totals, $key_of, $id_field, $unit_label, $source, optional $from_opname.
--}}
@php
    $n = fn (float $v): string => $v == 0 ? '-' : number_format($v, 2, ',', '.');
    $label = fn (array $block): string => strtoupper((string) ($block['name'] ?? $block['code']));
    $columns = array_sum(array_map(fn (array $block): int => count($block['machines']) + 1, $blocks));
@endphp
<!DOCTYPE html>
<html lang="id">
<head>@include('operasi.laporan.pembangkit.head', ['title' => $title.' - '.$unit->name, 'fontSize' => $columns > 18 ? 5.4 : 6.6])</head>
<body>
    @include('operasi.partials.kop-pengusahaan', ['unit' => $unit])
    <div class="title">{{ $title }}</div>
    <div class="period">{{ strtoupper($unit->name) }} &bull; {{ $period_label }}</div>
    <table class="grid">
        <thead>
            <tr>
                <th rowspan="2">NO</th>
                <th rowspan="2">TANGGAL</th>
                @foreach ($blocks as $block)
                    <th colspan="{{ count($block['machines']) + 1 }}">{{ $label($block) }} ({{ strtoupper($unit_label ?? ($block['unit_label'] ?? 'LITER')) }})</th>
                @endforeach
                <th rowspan="2">TOTAL</th>
            </tr>
            <tr>
                @foreach ($blocks as $block)
                    @foreach ($block['machines'] as $machine)
                        <th>{{ $machine['name'] }}</th>
                    @endforeach
                    <th>JUMLAH</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @foreach ($days as $i => $day)
                <tr>
                    <td class="c">{{ $i + 1 }}</td>
                    <td class="c">{{ $day['date']->format('d-m-Y') }}</td>
                    @foreach ($blocks as $block)
                        @foreach ($block['machines'] as $machine)
                            <td class="n">{{ $n($day['values'][$key_of($block[$id_field], $machine['id'])]) }}</td>
                        @endforeach
                        <td class="n" style="font-weight: bold;">{{ $n($day['by_block'][(string) $block[$id_field]]) }}</td>
                    @endforeach
                    <td class="n" style="font-weight: bold;">{{ $n($day['total']) }}</td>
                </tr>
            @endforeach
            <tr class="total">
                <td colspan="2" class="c">JUMLAH</td>
                @foreach ($blocks as $block)
                    @foreach ($block['machines'] as $machine)
                        <td class="n">{{ $n($totals['values'][$key_of($block[$id_field], $machine['id'])]) }}</td>
                    @endforeach
                    <td class="n">{{ $n($totals['by_block'][(string) $block[$id_field]]) }}</td>
                @endforeach
                <td class="n">{{ $n($totals['total']) }}</td>
            </tr>
        </tbody>
    </table>
    @if ($from_opname ?? false)
        {{-- Opname Pelumas is per unit: no mesin to print (LaporanPembangkitPages::pemakaianPelumas). --}}
        <div class="note">Sumber: Opname Pelumas (Input Operator), dicatat per jenis pelumas untuk satu unit sehingga tercetak di kolom JUMLAH. Angka per mesin: {{ $source }} (Input Laporan Operasi).</div>
    @else
        <div class="note">Sumber: {{ $source }} (Input Laporan Operasi).</div>
    @endif
</body>
</html>
