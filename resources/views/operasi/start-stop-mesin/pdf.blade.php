{{-- Start Stop Mesin (Akses 2) and Start Stop Engine (Operator, $judul). --}}
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>{{ $judul }} - {{ $unit->name }}</title>
    <style>
        @page { size: A4 landscape; margin: 8mm 8mm; }
        body { font-family: Arial, Helvetica, sans-serif; font-size: 8px; color: #000; margin: 0; }
        table { border-collapse: collapse; width: 100%; }
        .title { text-align: center; font-weight: bold; font-size: 11px; line-height: 1.4; margin: 2px 0 6px; }
        .sheet th, .sheet td { border: 0.5px solid #000; padding: 2px 3px; }
        .sheet th { font-size: 7.5px; text-align: center; background: #eef3f7; }
        .sheet td { text-align: center; }
        .sheet td.l { text-align: left; }
        .sheet td.jam, .sheet th.jam { background: #e2f0d9; font-weight: bold; }
        .sheet tr.ggn td { background: #fdecec; }
        .sheet td.ggn { color: #b42318; font-weight: bold; }
        .sheet tr.tot td { font-weight: bold; border-top: 1.1px solid #000; background: #fff2cc; }
    </style>
</head>
<body data-sheet="{{ $judul }}">
    @include('operasi.partials.kop-pengusahaan', ['unit' => $unit])
    @php
        $number = fn (?float $value): string => $value === null ? '' : rtrim(rtrim(number_format($value, 2, ',', '.'), '0'), ',');
    @endphp
    <div class="title">{{ strtoupper($judul) }}<br>BULAN {{ strtoupper($period_label) }}</div>
    <table class="sheet">
        <thead>
            <tr>
                <th rowspan="2" style="width: 3%;">NO</th>
                <th rowspan="2" style="width: 9%;">TANGGAL</th>
                <th rowspan="2" style="width: 16%;">MESIN</th>
                <th colspan="4">JAM OPERASI MESIN</th>
                <th rowspan="2" class="jam" style="width: 7%;">JAM OPERASI</th>
                <th rowspan="2" style="width: 8%;">PENYEBAB STOP</th>
                <th rowspan="2">KETERANGAN</th>
            </tr>
            <tr>
                <th style="width: 6%;">START</th>
                <th style="width: 6%;">CBG ON</th>
                <th style="width: 6%;">CBG OFF</th>
                <th style="width: 6%;">STOP</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $index => $row)
                <tr class="{{ $row['penyebab_stop'] === 'gangguan' ? 'ggn' : '' }}">
                    <td>{{ $index + 1 }}</td>
                    <td>{{ $row['tanggal_label'] }}</td>
                    <td class="l">{{ $row['mesin'] }}</td>
                    <td>{{ $row['start_time'] }}</td>
                    <td>{{ $row['cbg_on'] }}</td>
                    <td>{{ $row['cbg_off'] }}</td>
                    <td>{{ $row['stop_time'] }}</td>
                    <td class="jam">{{ $number($row['jam_operasi']) }}</td>
                    <td class="{{ $row['penyebab_stop'] === 'gangguan' ? 'ggn' : '' }}">{{ $penyebab[$row['penyebab_stop']] ?? $row['penyebab_stop'] }}</td>
                    <td class="l">{{ $row['keterangan'] }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="10" style="padding: 14px;">Belum ada data start stop bulan ini.</td>
                </tr>
            @endforelse
            @if ($rows !== [])
                <tr class="tot">
                    <td colspan="7" style="text-align: right;">TOTAL JAM OPERASI</td>
                    <td>{{ $number($total_jam) }}</td>
                    <td class="ggn">{{ $gangguan }}× gangguan</td>
                    <td></td>
                </tr>
            @endif
        </tbody>
    </table>
</body>
</html>
