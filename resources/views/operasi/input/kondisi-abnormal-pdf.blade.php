<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Laporan Kondisi Abnormal dan Gangguan Pembangkit - {{ $unit->name }} - {{ $monthName }} {{ $year }}</title>
    <style>
        @page {
            size: A4 landscape;
            margin: 7mm;
        }
        * {
            box-sizing: border-box;
        }
        body {
            font-family: 'DejaVu Sans', Arial, Helvetica, sans-serif;
            font-size: 7.5px;
            color: #000;
            background: #fff;
            margin: 0;
            padding: 0;
        }
        .header-table {
            width: 100%;
            border-collapse: collapse;
            border: 2px solid #000;
            margin-bottom: 4px;
        }
        .header-table td {
            vertical-align: middle;
            border: 1px solid #000;
        }
        .logo-box-left {
            width: 130px;
            text-align: center;
            padding: 3px;
        }
        .logo-box-left img {
            max-height: 40px;
            max-width: 120px;
        }
        .logo-box-right {
            width: 130px;
            text-align: center;
            padding: 3px;
        }
        .logo-box-right img {
            max-height: 40px;
            max-width: 120px;
        }
        .title-box {
            text-align: center;
            padding: 3px 6px;
        }
        .title-box h1 {
            margin: 0;
            font-size: 9.5px;
            font-weight: bold;
            line-height: 1.2;
            text-transform: uppercase;
        }
        .title-box h2 {
            margin: 1.5px 0 0 0;
            font-size: 9px;
            font-weight: bold;
            line-height: 1.2;
            text-transform: uppercase;
        }
        .title-box h3 {
            margin: 1.5px 0 0 0;
            font-size: 9.5px;
            font-weight: bold;
            line-height: 1.2;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        .section-header {
            width: 100%;
            background-color: #ea7315;
            color: #000;
            font-weight: bold;
            font-size: 9.5px;
            text-align: center;
            padding: 4px 0;
            border: 1.5px solid #000;
            border-bottom: none;
            text-transform: uppercase;
        }
        .data-table {
            width: 100%;
            border-collapse: collapse;
            border: 2px solid #000;
            font-size: 7.5px;
        }
        .data-table th, .data-table td {
            border: 1px solid #000;
            padding: 2.5px 4px;
            vertical-align: middle;
        }
        .data-table thead th {
            background-color: #ea7315;
            color: #000;
            font-weight: bold;
            text-align: center;
            font-size: 8px;
        }
        .text-center {
            text-align: center !important;
        }
        .text-right {
            text-align: right !important;
        }
        .font-bold {
            font-weight: bold;
        }
        /* A ticked follow-up is green (user, 2027-01-02). Not `cell-check`: the HAR report
           styles that name for cells with only a tick, which enlarges the keterangan. */
        .tl-check { background-color: #bbf7d0; color: #14532d; }
        .muted { color: #444; font-size: 6.5px; }
        .eviden img { max-width: 56px; max-height: 42px; }
        .note-box {
            margin-top: 6px;
            font-size: 7.5px;
            font-weight: bold;
            line-height: 1.4;
        }
    </style>
</head>
<body>

    <table class="header-table">
        <tr>
            <td class="logo-box-left">
                @if($logoLeft)
                    <img src="{{ $logoLeft }}" alt="PLN Nusantara Power">
                @else
                    <strong>PLN Nusantara Power</strong>
                @endif
            </td>
            <td class="title-box">
                <h1>JASA PENDUKUNG TEKNIS UP KENDARI 11 SITE & 6 SITE -KIT</h1>
                <h2>LAPORAN PROJECT {{ strtoupper($unit->name) }}</h2>
                <h3>LAPORAN KONDISI ABNORMAL DAN GANGGUAN PEMBANGKIT</h3>
                <div style="font-size: 7.5px; font-weight: normal; margin-top: 2px;">
                    Periode: {{ $monthName }} {{ $year }}
                </div>
            </td>
            <td class="logo-box-right">
                @if($logoRight)
                    <img src="{{ $logoRight }}" alt="MKP">
                @else
                    <strong>MITRA KARYA PRIMA</strong>
                @endif
            </td>
        </tr>
    </table>

    <div class="section-header">
        LAPORAN KONDISI ABNORMAL DAN GANGGUAN PEMBANGKIT
    </div>

    @php
        // Column widths as a share of the page width (the px are the design
        // ratios), so the table never runs past the right margin of A4 landscape.
        $tindakWidth = count($tindakPendek) > 0 ? 24 * (count($tindakPendek) - 1) + 70 : 0;
        $widthTotal = 20 + 115 + 46 + 44 + 34 + 48 + 34 + 75 + 92 + $tindakWidth + 85 + 80 + 80 + 62;
        $w = fn (int $px): string => round($px / $widthTotal * 100, 3).'%';
    @endphp
    <table class="data-table" style="table-layout: fixed;">
        <thead>
            <tr>
                <th rowspan="2" style="width: {{ $w(20) }};">NO</th>
                <th rowspan="2" style="width: {{ $w(115) }};">INDIKASI / URAIAN KONDISI</th>
                <th rowspan="2" style="width: {{ $w(46) }};">TANGGAL</th>
                <th colspan="4">STATUS &amp; DURASI (JAM)</th>
                <th rowspan="2" style="width: {{ $w(75) }};">PARAMETER TERKAIT</th>
                <th rowspan="2" style="width: {{ $w(92) }};">KRONOLOGI (GANGGUAN)</th>
                <th colspan="{{ count($tindakPendek) }}">TINDAK LANJUT JANGKA PENDEK</th>
                <th rowspan="2" style="width: {{ $w(85) }};">TINDAK LANJUT JANGKA PANJANG</th>
                <th rowspan="2" style="width: {{ $w(80) }};">DAMPAK TERHADAP SISTEM</th>
                <th rowspan="2" style="width: {{ $w(80) }};">DAMPAK TERHADAP PEMBANGKIT</th>
                <th rowspan="2" style="width: {{ $w(62) }};">EVIDEN</th>
            </tr>
            <tr>
                <th style="width: {{ $w(44) }}; font-size: 6px;">ABNORMAL</th>
                <th style="width: {{ $w(34) }}; font-size: 6px;">DURASI</th>
                <th style="width: {{ $w(48) }}; font-size: 6px;">GANGGUAN</th>
                <th style="width: {{ $w(34) }}; font-size: 6px;">DURASI</th>
                @foreach($tindakPendek as $label)
                    <th style="width: {{ $w($loop->last ? 70 : 24) }}; font-size: 6px;">{{ strtoupper($label) }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @forelse($rows as $row)
                <tr>
                    <td class="text-center font-bold">{{ $row['no_urut'] }}</td>
                    <td>{{ $row['uraian_kondisi'] }}@if($row['mesin'] !== '' || $row['peralatan'] !== '')<br><span style="font-size: 7px;">{{ collect([$row['mesin'], $row['peralatan']])->filter()->implode(' · ') }}</span>@endif</td>
                    <td class="text-center">{{ $row['tanggal'] }}</td>
                    <td class="text-center font-bold">{{ $row['is_abnormal'] }}</td>
                    <td class="text-center">{{ $row['durasi_abnormal'] }}</td>
                    <td class="text-center font-bold">{{ $row['is_gangguan'] }}</td>
                    <td class="text-center">{{ $row['durasi_gangguan'] }}@if($row['jam_mulai'] !== '' && $row['jam_selesai'] !== '')<br><span style="font-size: 7px;">{{ $row['jam_mulai'] }}–{{ $row['jam_selesai'] }}</span>@endif</td>
                    <td>{{ $row['parameter_terkait'] }}</td>
                    <td style="white-space: pre-line;">{{ $row['kronologi'] }}</td>
                    @foreach(array_keys($tindakPendek) as $key)
                        @if($loop->last)
                            {{-- Lainnya: the tick plus the keterangan of the short-term follow-up. --}}
                            <td class="{{ $row[$key] ? 'tl-check' : '' }}">@if($row[$key])<span class="font-bold">&#10003;</span> @endif{{ $row['tl_pendek_keterangan'] }}</td>
                        @else
                            <td class="text-center font-bold{{ $row[$key] ? ' tl-check' : '' }}">{{ $row[$key] ? '✓' : '' }}</td>
                        @endif
                    @endforeach
                    <td>{{ $row['tl_panjang'] }}</td>
                    <td>{{ $row['dampak_sistem'] }}</td>
                    <td>{{ $row['dampak_pembangkit'] }}</td>
                    <td class="text-center eviden">@if($row['eviden_url'])<img src="{{ $row['eviden_url'] }}" alt="Eviden">@endif</td>
                </tr>
            @empty
                <tr>
                    <td colspan="{{ 13 + count($tindakPendek) }}" class="text-center">Belum ada laporan kondisi abnormal / gangguan pada periode ini.</td>
                </tr>
            @endforelse
            <tr style="background-color: #f9f9f9;" class="font-bold">
                <td colspan="3" class="text-center font-bold">TOTAL</td>
                <td class="text-center">{{ $totalAbnormalCount }}</td>
                <td class="text-center">{{ $totalAbnormalDurasi > 0 ? $totalAbnormalDurasi : 0 }}</td>
                <td class="text-center">{{ $totalGangguanCount }}</td>
                <td class="text-center">{{ $totalGangguanDurasi > 0 ? $totalGangguanDurasi : 0 }}</td>
                <td colspan="2"></td>
                @foreach(array_keys($tindakPendek) as $key)
                    <td class="text-center">{{ $totalTindakPendek[$key] ?? 0 }}</td>
                @endforeach
                <td colspan="4"></td>
            </tr>
        </tbody>
    </table>

    <div class="note-box">
        NOTE : 1. KOLOM ABNORMAL DAN GANGGUAN DI ISI ANGKA 1<br>
        2. KOLOM DURASI DI ISI JAM<br>
        3. TINDAK LANJUT JANGKA PENDEK: SR = SERVICE REQUEST, FLM = FIRST LINE MAINTENANCE, LAINNYA = TULISKAN KETERANGANNYA<br>
        4. KRONOLOGI DIISI UNTUK KEJADIAN GANGGUAN
    </div>

</body>
</html>
