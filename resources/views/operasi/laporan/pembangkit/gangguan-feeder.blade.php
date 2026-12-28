{{--
    GANGGUAN FEEDER (LaporanPembangkitPages::gangguanFeeder): the feeder
    kejadian of the Lembar Mutasi. A4 portrait.
    Params: $unit, $period_label, $rows.
--}}
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Gangguan Feeder - {{ $unit->name }}</title>
    <style>
        @page { size: A4 portrait; margin: 10mm 10mm; }
        body { font-family: Arial, Helvetica, sans-serif; font-size: 8.5px; color: #000; margin: 0; }
        table { border-collapse: collapse; width: 100%; }
        .title { text-align: center; font-family: 'Times New Roman', serif; font-weight: bold; font-size: 13px; line-height: 1.4; margin: 4px 0 6px; }
        .unit { font-family: 'Courier New', monospace; font-weight: bold; font-size: 9px; margin-bottom: 2px; }
        .sheet th, .sheet td { border: 0.6px solid #000; padding: 3px 4px; vertical-align: top; }
        .sheet th { font-size: 8px; text-align: center; }
        .sheet td.c { text-align: center; }
        .notes { margin-top: 8px; font-size: 8px; line-height: 1.5; }
    </style>
</head>
<body>
    @include('operasi.partials.kop-pengusahaan', ['unit' => $unit])

    <div class="title">GANGGUAN FEEDER<br>BULAN {{ $period_label }}</div>
    <div class="unit">{{ strtoupper($unit->name) }}</div>

    <table class="sheet">
        <thead>
            <tr>
                <th style="width: 6%;">NO</th>
                <th style="width: 13%;">TANGGAL</th>
                <th style="width: 9%;">SHIFT</th>
                <th style="width: 9%;">JAM</th>
                <th style="width: 20%;">FEEDER</th>
                <th>URAIAN</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $index => $row)
                <tr>
                    <td class="c">{{ $index + 1 }}</td>
                    <td class="c">{{ $row['tanggal']->format('d/m/Y') }}</td>
                    <td class="c">{{ $row['shift'] }}</td>
                    <td class="c">{{ $row['jam'] ?? '-' }}</td>
                    <td>{{ $row['feeder'] ?? '-' }}</td>
                    <td>{{ $row['uraian'] }}</td>
                </tr>
            @empty
                <tr><td colspan="6" class="c" style="padding: 14px 4px;">Tidak ada gangguan feeder yang dicatat operator pada bulan ini.</td></tr>
            @endforelse
        </tbody>
    </table>

    <div class="notes">Sumber: Lembar Mutasi Operator, bagian Gangguan Feeder / Start-Stop Mesin.</div>
</body>
</html>
