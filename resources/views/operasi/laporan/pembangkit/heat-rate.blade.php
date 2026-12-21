{{--
    HEAT RATE, EFISIENSI THERMAL DAN SFC (LaporanPembangkitPages::heatRate).
    Columns per jenis BBM of the unit (pemakaian + nilai kalor); gas has no
    input yet. Params: $unit, $period_label, $fuels, $rows, $totals.
--}}
@php
    $n = fn (float $v, int $d = 2): string => $v == 0 ? '-' : number_format($v, $d, ',', '.');
@endphp
<!DOCTYPE html>
<html lang="id">
<head>@include('operasi.laporan.pembangkit.head', ['title' => 'Heat Rate - '.$unit->name, 'fontSize' => 6.2])</head>
<body>
    @include('operasi.partials.kop-pengusahaan', ['unit' => $unit])
    <div class="title">HEAT RATE, EFISIENSI THERMAL DAN SFC</div>
    <div class="period">{{ strtoupper($unit->name) }} &bull; BULAN : {{ $period_label }}</div>
    <table class="grid">
        <thead>
            <tr>
                <th rowspan="2">NO</th>
                <th rowspan="2">NAMA MESIN</th>
                <th rowspan="2">DAYA MAMPU GROSS (KW)</th>
                <th colspan="3">PRODUKSI GROSS (KWH)</th>
                <th colspan="3">PENJUALAN NETTO (KWH)</th>
                @foreach ($fuels as $fuel)
                    <th rowspan="2">PEMAKAIAN {{ strtoupper($fuel['code']) }} (LITER)</th>
                    <th rowspan="2">KALOR {{ strtoupper($fuel['code']) }} (KCAL/LTR)</th>
                @endforeach
                <th rowspan="2">TOTAL PEMAKAIAN BBM (LITER)</th>
                <th rowspan="2">PEMAKAIAN GAS (MMBTU)</th>
                <th rowspan="2">KALOR GAS</th>
                <th rowspan="2">KALORI TOTAL (KCAL)</th>
                <th rowspan="2">GPHR (KCAL/KWH)</th>
                <th rowspan="2">NPHR (KCAL/KWH)</th>
                <th rowspan="2">EFF. THERMAL (%)</th>
                <th rowspan="2">SFC (L/KWH)</th>
                <th rowspan="2">SGC</th>
            </tr>
            <tr>
                <th>BBM</th><th>GAS</th><th>TOTAL</th>
                <th>BBM</th><th>GAS</th><th>TOTAL</th>
            </tr>
        </thead>
        <tbody>
            @foreach ([...array_map(fn ($r) => ['row' => $r, 'total' => false], $rows), ['row' => $totals + ['name' => 'TOTAL'], 'total' => true]] as $i => $item)
                @php $row = $item['row']; @endphp
                <tr @class(['total' => $item['total']])>
                    @if ($item['total'])
                        <td colspan="2" class="c">TOTAL</td>
                    @else
                        <td class="c">{{ $i + 1 }}</td>
                        <td>{{ $row['name'] }}</td>
                    @endif
                    <td class="n">{{ $n((float) $row['gross_kw'], 0) }}</td>
                    <td class="n">{{ $n((float) $row['produksi'], 0) }}</td>
                    <td class="n">-</td>
                    <td class="n">{{ $n((float) $row['produksi'], 0) }}</td>
                    <td class="n">{{ $n((float) $row['netto'], 0) }}</td>
                    <td class="n">-</td>
                    <td class="n">{{ $n((float) $row['netto'], 0) }}</td>
                    @foreach ($fuels as $fuel)
                        <td class="n">{{ $n((float) $row['liters'][$fuel['code']], 0) }}</td>
                        <td class="n">{{ $n((float) $fuel['kalor'], 2) }}</td>
                    @endforeach
                    <td class="n">{{ $n((float) $row['total_liter'], 0) }}</td>
                    <td class="n">-</td>
                    <td class="n">-</td>
                    <td class="n">{{ $n((float) $row['kalori'], 0) }}</td>
                    <td class="n">{{ $n((float) $row['gphr'], 2) }}</td>
                    <td class="n">{{ $n((float) $row['nphr'], 2) }}</td>
                    <td class="n">{{ $n((float) $row['efisiensi'], 2) }}</td>
                    <td class="n">{{ $n((float) $row['sfc'], 4) }}</td>
                    <td class="n">-</td>
                </tr>
            @endforeach
        </tbody>
    </table>
    <div class="note">
        Sumber: Stand kWh Harian (produksi gross / netto), Pemakaian Bahan Bakar per jenis BBM, nilai kalor dari Rekap Penerimaan BBM
        @foreach ($fuels as $fuel)
            &bull; {{ strtoupper($fuel['code']) }}: {{ $fuel['kalor_from_receipts'] ? 'rata-rata tertimbang penerimaan bulan ini' : 'nilai standar '.number_format($fuel['kalor'], 2, ',', '.').' kcal/L (belum diisi di Rekap Penerimaan BBM)' }}
        @endforeach
        . GPHR = kalori / kWh gross, NPHR = kalori / kWh netto, Efisiensi = 860 / GPHR &times; 100%, SFC = liter / kWh gross.
    </div>
</body>
</html>
