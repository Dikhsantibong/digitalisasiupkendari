{{--
    BEBAN HARIAN TERTINGGI (LaporanPembangkitPages::bebanHarian): per day the
    highest load of all mesin together, with the pagi and malam peak. A4
    portrait, in the style of Beban Tertinggi (operasi.mesin-harian.pdf).
    Params: $unit, $period_label, $days, $peak, $average.
--}}
@php
    $kw = fn (?array $slot): string => $slot === null ? '-' : number_format($slot['kw'], 0, ',', '.');
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Beban Harian Tertinggi - {{ $unit->name }}</title>
    <style>
        @page { size: A4 portrait; margin: 10mm 10mm; }
        body { font-family: Arial, Helvetica, sans-serif; font-size: 8.5px; color: #000; margin: 0; }
        table { border-collapse: collapse; width: 100%; }
        .title { text-align: center; font-family: 'Times New Roman', serif; font-weight: bold; font-size: 13px; line-height: 1.4; margin: 4px 0 6px; }
        .unit { font-family: 'Courier New', monospace; font-weight: bold; font-size: 9px; margin-bottom: 2px; }
        .sheet th, .sheet td { border: 0.6px solid #000; padding: 2.5px 4px; }
        .sheet th { font-size: 8px; text-align: center; }
        .sheet td { text-align: right; }
        .sheet td.d { text-align: center; font-weight: bold; }
        .sheet td.c { text-align: center; }
        .sheet td.sum { font-weight: bold; }
        .sheet tr.jmh td { font-weight: bold; border-top: 1.2px solid #000; }
        .notes { margin-top: 8px; font-size: 8px; line-height: 1.5; }
    </style>
</head>
<body>
    @include('operasi.partials.kop-pengusahaan', ['unit' => $unit])

    <div class="title">BEBAN HARIAN TERTINGGI<br>BULAN {{ $period_label }}</div>
    <div class="unit">{{ strtoupper($unit->name) }}</div>

    <table class="sheet">
        <thead>
            <tr>
                <th rowspan="2" style="width: 8%;">TGL</th>
                <th colspan="3">BEBAN TERTINGGI</th>
                <th colspan="2">PUNCAK PAGI (00:00 - 17:00)</th>
                <th colspan="2">PUNCAK MALAM (18:00 - 24:00)</th>
            </tr>
            <tr>
                <th style="width: 15%;">KW</th>
                <th style="width: 11%;">JAM</th>
                <th style="width: 14%;">MESIN OPERASI</th>
                <th style="width: 15%;">KW</th>
                <th style="width: 11%;">JAM</th>
                <th style="width: 15%;">KW</th>
                <th style="width: 11%;">JAM</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($days as $day => $row)
                <tr>
                    <td class="d">{{ $day }}</td>
                    <td class="sum">{{ $kw($row['tertinggi'] ?? null) }}</td>
                    <td class="c">{{ $row['tertinggi']['jam'] ?? '-' }}</td>
                    <td class="c">{{ $row['tertinggi']['mesin'] ?? '-' }}</td>
                    <td>{{ $kw($row['pagi'] ?? null) }}</td>
                    <td class="c">{{ $row['pagi']['jam'] ?? '-' }}</td>
                    <td>{{ $kw($row['malam'] ?? null) }}</td>
                    <td class="c">{{ $row['malam']['jam'] ?? '-' }}</td>
                </tr>
            @endforeach
            <tr class="jmh">
                <td class="d">MAKS</td>
                <td>{{ $kw($peak) }}</td>
                <td class="c">{{ $peak['jam'] ?? '-' }}</td>
                <td class="c">{{ $peak === null ? '-' : 'Tanggal '.$peak['day'] }}</td>
                <td colspan="2" class="c">RATA-RATA PER HARI</td>
                <td colspan="2" class="c">{{ $average > 0 ? number_format($average, 0, ',', '.').' KW' : '-' }}</td>
            </tr>
        </tbody>
    </table>

    <div class="notes">Beban tertinggi = jumlah beban seluruh mesin pada jam yang sama. Sumber: Logsheet Operator.</div>
</body>
</html>
