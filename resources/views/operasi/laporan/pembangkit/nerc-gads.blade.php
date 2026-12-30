{{--
    DATA - DATA OPERASI (NERC - GADS) (LaporanPembangkitPages::nercGads) and
    the Keterangan of its terms. Params: $unit, $period_label, $rows, $totals,
    $title (optional).
--}}
@php
    $n = fn (float $v, int $d = 2): string => $v == 0 ? '-' : number_format($v, $d, ',', '.');
    $cols = [
        ['terpasang', 0], ['gross_kw', 0], ['netto_kw', 0], ['ph', 2], ['ah', 2], ['sh', 2],
        ['poh', 2], ['moh', 2], ['foh', 2], ['rsh', 2],
        ['outage_omc', 2], ['efdh', 2], ['epdh', 2], ['emdh', 2], ['derat_omc', 2],
        ['start_total', 0], ['start_gagal', 0], ['gangguan_dalam', 0], ['gangguan_luar', 0],
        ['produksi_gross', 0], ['produksi_nett', 0],
        ['ps_sentral', 0], ['susut_trafo', 0], ['energi_import', 0], ['ps_st', 0], ['susut_trafo_pct', 2],
        ['gcf', 2], ['ncf', 2], ['eaf', 2], ['efor', 2], ['sof', 2], ['sdof', 0],
    ];
    $legend = [
        'GCF' => 'Gross Capacity Factor = produksi gross / (daya terpasang × PH) × 100%',
        'NCF' => 'Net Capacity Factor = produksi netto / (daya mampu netto × PH) × 100%',
        'EAF' => 'Equivalent Availability Factor = (AH − EPDH − EMDH − EFDH) / PH × 100%',
        'EFOR' => 'Equivalent Forced Outage Rate = (FOH + EFDH) / (FOH + SH + EFDHRS) × 100%',
        'SOF' => 'Scheduled Outage Factor = (POH + MOH) / PH × 100%',
        'SdOF' => 'Sudden Outage Frequency = jumlah gangguan (trip) mesin',
        'PH' => 'Period Hours (jam periode)',
        'AH' => 'Available Hours = SH + RSH',
        'SH' => 'Service Hours (jam operasi)',
        'POH / MOH / FOH' => 'Planned / Maintenance / Forced Outage Hours',
        'RSH' => 'Reserve Shutdown Hours (standby)',
        'EFDH / EPDH / EMDH' => 'Equivalent Forced / Planned / Maintenance Derated Hours',
        'OMC' => 'Outside Management Control',
    ];
@endphp
<!DOCTYPE html>
<html lang="id">
<head>@include('operasi.laporan.pembangkit.head', ['title' => 'NERC-GADS - '.$unit->name, 'fontSize' => 5.4])<style>table.grid th, table.grid td { padding: 2px 1.4px; }</style></head>
<body>
    @include('operasi.partials.kop-pengusahaan', ['unit' => $unit])
    <div class="title">{{ $title ?? 'DATA - DATA OPERASI (NERC - GADS)' }}</div>
    <div class="period">{{ strtoupper($unit->name) }} &bull; BULAN : {{ $period_label }}</div>
    <table class="grid">
        <thead>
            <tr>
                <th rowspan="2">NO</th>
                <th rowspan="2">NAMA MESIN</th>
                <th rowspan="2">JENIS PEMBANGKIT</th>
                <th rowspan="2">KAPASITAS TERPASANG MANUFACTURE (KW)</th>
                <th rowspan="2">DAYA MAMPU GROSS (KW)</th>
                <th rowspan="2">DAYA MAMPU NETTO / PASOK (KW)</th>
                <th rowspan="2">PH</th>
                <th rowspan="2">AH</th>
                <th rowspan="2">SH</th>
                <th colspan="3">JAM TIDAK TERSEDIA</th>
                <th>STANDBY</th>
                <th colspan="5">JAM GANGGUAN</th>
                <th colspan="2">JUMLAH START</th>
                <th colspan="2">JUMLAH GANGGUAN</th>
                <th colspan="2">JUMLAH PRODUKSI (KWH)</th>
                <th colspan="5">JUMLAH PEMAKAIAN SENDIRI + SUSUT TRAFO</th>
                <th colspan="6">KINERJA (%)</th>
            </tr>
            <tr>
                <th>POH</th><th>MOH</th><th>FOH</th>
                <th>RSH</th>
                <th>OUTAGE OMC</th><th>EFDH</th><th>EPDH</th><th>EMDH</th><th>DERAT OMC</th>
                <th>TOTAL</th><th>GAGAL</th>
                <th>DALAM</th><th>LUAR</th>
                <th>GROSS</th><th>NETT</th>
                <th>PS SENTRAL</th><th>SUSUT TRAFO</th><th>ENERGI IMPORT</th><th>PS SENTRAL + ST</th><th>SUSUT TRAFO (%)</th>
                <th>GCF</th><th>NCF</th><th>EAF</th><th>EFOR</th><th>SOF</th><th>SdOF</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $i => $row)
                <tr>
                    <td class="c">{{ $i + 1 }}</td>
                    <td>{{ $row['name'] }}</td>
                    <td class="c">{{ $row['jenis'] }}</td>
                    @foreach ($cols as [$field, $digits])
                        <td class="n">{{ $n((float) $row[$field], $digits) }}</td>
                    @endforeach
                </tr>
            @empty
                <tr><td colspan="35" class="c">Belum ada mesin aktif.</td></tr>
            @endforelse
            <tr class="total">
                <td colspan="3" class="c">TOTAL</td>
                @foreach ($cols as [$field, $digits])
                    <td class="n">{{ $n((float) $totals[$field], $digits) }}</td>
                @endforeach
            </tr>
        </tbody>
    </table>
    <table style="width: 100%; border-collapse: collapse; margin-top: 6px; font-size: 6.4px; page-break-inside: avoid;">
        <tr><td colspan="4" style="font-weight: bold; padding-bottom: 2px;">KETERANGAN :</td></tr>
        @foreach (array_chunk($legend, 2, true) as $pair)
            <tr>
                @foreach ($pair as $term => $meaning)
                    <td style="width: 7%; font-weight: bold; vertical-align: top;">{{ $term }}</td>
                    <td style="width: 43%; vertical-align: top;">{{ $meaning }}</td>
                @endforeach
            </tr>
        @endforeach
    </table>
    <div class="note">Sumber: Jam Pembangkit, Stand kWh Harian, Start Stop Mesin, Jumlah Kali Gangguan dan Data Kinerja Pembangkit Termal (Input Laporan Operasi). Derating, OMC, gagal start, gangguan luar, susut trafo dan energi import belum memiliki inputan (0).</div>
</body>
</html>
