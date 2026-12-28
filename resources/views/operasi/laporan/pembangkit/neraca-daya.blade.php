{{--
    NERACA DAYA (LaporanPembangkitPages::neracaDaya): daya terpasang, DMN,
    DMN/SLO and DMP per mesin from Master Mesin next to its highest load, and
    the cadangan daya at the highest load of the unit. A4 portrait, in the
    style of Beban Harian Tertinggi.
    Params: $unit, $period_label, $groups, $totals, $missing, $peak, $reserve.
--}}
@php
    $kw = fn (?float $value): string => $value === null ? '-' : number_format($value, 0, ',', '.');
    $no = 0;
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Neraca Daya - {{ $unit->name }}</title>
    <style>
        @page { size: A4 portrait; margin: 10mm 10mm; }
        body { font-family: Arial, Helvetica, sans-serif; font-size: 8.5px; color: #000; margin: 0; }
        table { border-collapse: collapse; width: 100%; }
        .title { text-align: center; font-family: 'Times New Roman', serif; font-weight: bold; font-size: 13px; line-height: 1.4; margin: 4px 0 6px; }
        .unit { font-family: 'Courier New', monospace; font-weight: bold; font-size: 9px; margin-bottom: 2px; }
        .sheet th, .sheet td { border: 0.6px solid #000; padding: 2.5px 4px; }
        .sheet th { font-size: 8px; text-align: center; }
        .sheet td { text-align: right; }
        .sheet td.c { text-align: center; }
        .sheet td.l { text-align: left; }
        .sheet tr.group td { text-align: left; font-weight: bold; }
        .sheet tr.jmh td { font-weight: bold; border-top: 1.2px solid #000; }
        .sheet tr.sum td { font-weight: bold; }
        .notes { margin-top: 8px; font-size: 8px; line-height: 1.5; }
    </style>
</head>
<body>
    @include('operasi.partials.kop-pengusahaan', ['unit' => $unit])

    <div class="title">NERACA DAYA<br>BULAN {{ $period_label }}</div>
    <div class="unit">{{ strtoupper($unit->name) }}</div>

    <table class="sheet">
        <thead>
            <tr>
                <th style="width: 6%;">NO.</th>
                <th>MESIN</th>
                <th style="width: 15%;">DAYA TERPASANG (KW)</th>
                <th style="width: 13%;">DMN (KW)</th>
                <th style="width: 13%;">DMN/SLO (KW)</th>
                <th style="width: 13%;">DMP (KW)</th>
                <th style="width: 15%;">BEBAN TERTINGGI (KW)</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($groups as $group)
                @if (count($groups) > 1)
                    <tr class="group"><td colspan="7">{{ strtoupper($group['unit']) }}</td></tr>
                @endif
                @foreach ($group['rows'] as $row)
                    <tr>
                        <td class="c">{{ ++$no }}</td>
                        <td class="l">{{ $row['name'] }}</td>
                        <td>{{ $kw($row['terpasang']) }}</td>
                        <td>{{ $kw($row['dmn']) }}</td>
                        <td>{{ $kw($row['dmn_slo']) }}</td>
                        <td>{{ $kw($row['dmp']) }}</td>
                        <td>{{ $row['beban'] > 0 ? $kw($row['beban']) : '-' }}</td>
                    </tr>
                @endforeach
            @endforeach
            <tr class="jmh">
                <td colspan="2" class="c">JUMLAH</td>
                <td>{{ $kw($totals['terpasang']) }}</td>
                <td>{{ $kw($totals['dmn']) }}</td>
                <td>{{ $kw($totals['dmn_slo']) }}</td>
                <td>{{ $kw($totals['dmp']) }}</td>
                <td></td>
            </tr>
            <tr class="sum">
                <td colspan="6" class="l">BEBAN PUNCAK BERSAMA{{ $peak === null ? '' : ' (TANGGAL '.$peak['day'].', JAM '.$peak['jam'].')' }}</td>
                <td>{{ $kw($peak['kw'] ?? null) }}</td>
            </tr>
            <tr class="sum">
                <td colspan="6" class="l">CADANGAN DAYA (JUMLAH DMP - BEBAN PUNCAK BERSAMA)</td>
                <td>{{ $kw($reserve) }}</td>
            </tr>
        </tbody>
    </table>

    <div class="notes">
        DMN = Daya Mampu Netto. DMN/SLO = Daya Mampu Netto pada Sertifikat Laik Operasi. DMP = Daya Mampu Pasok.<br>
        Beban puncak bersama = jumlah beban seluruh mesin pada jam yang sama. Sumber: Master Mesin dan Logsheet Operator.
        @foreach ($missing as $label => $names)
            <br>{{ $label }} belum diisi di Master Mesin, tidak masuk jumlah: {{ implode(', ', $names) }}.@if ($label === 'DMP') Cadangan daya baru dihitung setelah DMP seluruh mesin terisi.@endif
        @endforeach
    </div>
</body>
</html>
