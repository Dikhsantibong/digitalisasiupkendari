<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Jadwal Piket Oncall PdM - {{ $unit->name }}</title>
    <style>
        @page {
            size: A4 landscape;
            margin: 8mm 8mm 8mm 8mm;
        }
        * {
            box-sizing: border-box;
        }
        body {
            font-family: 'DejaVu Sans', Arial, Helvetica, sans-serif;
            font-size: 8px;
            color: #000;
            background: #fff;
            margin: 0;
            padding: 0;
        }
        .header-table {
            width: 100%;
            border-collapse: collapse;
            border: 1.5px solid #000;
            margin-bottom: 8px;
        }
        .header-table td {
            vertical-align: middle;
            border: 1px solid #000;
        }
        .logo-box {
            width: 140px;
            text-align: center;
            padding: 2px;
        }
        .logo-box img {
            max-height: 48px;
            max-width: 130px;
        }
        .title-box {
            text-align: center;
            padding: 2px 8px;
        }
        .title-box h1 {
            margin: 0;
            font-size: 11px;
            font-weight: bold;
            line-height: 1.3;
            text-transform: uppercase;
        }
        .title-box h2 {
            margin: 2px 0 0 0;
            font-size: 10.5px;
            font-weight: bold;
            line-height: 1.3;
            text-transform: uppercase;
        }
        .title-box h3 {
            margin: 2px 0 0 0;
            font-size: 10px;
            font-weight: bold;
            line-height: 1.3;
            text-transform: uppercase;
        }
        .data-table {
            width: 100%;
            border-collapse: collapse;
            border: 1.5px solid #000;
            font-size: 7px;
            table-layout: fixed;
        }
        .data-table th, .data-table td {
            border: 1px solid #000;
            padding: 2px 1px;
            text-align: center;
            vertical-align: middle;
            word-wrap: break-word;
            overflow-wrap: break-word;
        }
        .pair-top {
            border-bottom-color: #ffffff !important;
        }
        .pair-bot {
            border-top-color: #ffffff !important;
        }
        .data-table thead th {
            background-color: #163a5f;
            font-weight: bold;
            color: #ffffff;
        }
        .th-day-red {
            background-color: #991b1b !important;
            color: #ffffff !important;
            font-weight: bold;
        }
        .category-row td {
            background-color: #dbe7f3;
            color: #0b2545;
            font-weight: bold;
            padding: 3px 4px;
        }
        .category-name {
            text-align: left !important;
            padding-left: 6px !important;
            font-weight: bold;
            text-transform: uppercase;
        }
        .person-name {
            text-align: left !important;
            padding-left: 4px !important;
            font-weight: bold;
            text-transform: uppercase;
        }
        .subrow-label {
            font-size: 6px;
            font-weight: bold;
            background-color: #fafafa;
        }
        .cell-piket-red {
            background-color: #dc2626 !important;
            color: #ffffff !important;
            font-weight: bold;
        }
        .cell-rencana {
            background-color: #fef3c7 !important;
            font-weight: bold;
            color: #000000;
        }
        .cell-realisasi {
            background-color: #d1fae5 !important;
            font-weight: bold;
            color: #000000;
        }
        .cell-red-idle {
            background-color: #fef2f2;
        }
        .phone-cell {
            font-size: 7.5px;
            text-align: left !important;
            padding-left: 4px !important;
        }
        .stat-cell {
            font-weight: bold;
            text-align: center;
        }
    </style>
</head>
<body>

    <table class="header-table">
        <tr>
            <td class="logo-box">
                @if($logoLeft)
                    <img src="{{ $logoLeft }}" alt="PLN Logo">
                @else
                    <strong>PLN Nusantara Power</strong>
                @endif
            </td>
            <td class="title-box">
                <h1>JASA PENDUKUNG TEKNIS 6 SITE UP KENDARI</h1>
                <h2>JADWAL PIKET ONCALL PDM &amp; MATLEV BULAN {{ $monthName }} {{ $year }}</h2>
                <h3>{{ strtoupper($unit->name) }}</h3>
            </td>
            <td class="logo-box">
                @if($logoRight)
                    <img src="{{ $logoRight }}" alt="MKP Logo">
                @else
                    <strong>Mitra Karya Prima</strong>
                @endif
            </td>
        </tr>
    </table>

    @php
        $dayCount = max(1, count($days));
        $dayBudget = 54.5;
        $eachDay = round($dayBudget / $dayCount, 3);
        $dayAcc = 0.0;
    @endphp
    <table class="data-table">
        <colgroup>
            <col style="width: 2.5%;">
            <col style="width: 12.5%;">
            <col style="width: 8.5%;">
            <col style="width: 6%;">
            @foreach($days as $day)
                @php
                    $dw = $loop->last ? round($dayBudget - $dayAcc, 3) : $eachDay;
                    $dayAcc += $dw;
                @endphp
                <col style="width: {{ $dw }}%;">
            @endforeach
            <col style="width: 4%;">
            <col style="width: 3.8%;">
            <col style="width: 4.1%;">
            <col style="width: 4.1%;">
        </colgroup>
        <thead>
            <tr>
                <th rowspan="2">No.</th>
                <th rowspan="2">Nama</th>
                <th rowspan="2">No. Hp</th>
                <th rowspan="2">RENCANA / REALISASI</th>
                <th colspan="{{ count($days) }}">{{ $monthName }} {{ $year }}</th>
                <th rowspan="2">RENCANA</th>
                <th rowspan="2">TARGET</th>
                <th rowspan="2">REALISASI</th>
                <th rowspan="2">A. KINERJA</th>
            </tr>
            <tr>
                @foreach($days as $day)
                    <th class="{{ $day['is_red'] ? 'th-day-red' : '' }}" style="padding: 2px 0;">
                        {{ $day['day'] }}
                    </th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @forelse($groups as $group)
                <tr class="category-row">
                    <td>{{ $group['roman'] }}</td>
                    <td colspan="3" class="category-name">{{ $group['kategori'] }}</td>
                    @foreach($days as $day)
                        <td></td>
                    @endforeach
                    <td></td>
                    <td></td>
                    <td></td>
                    <td></td>
                </tr>

                @foreach($group['personnel'] as $person)
                    @php
                        $rencanaList = $person['rencana'] ?? $person['piket'] ?? [];
                        $realisasiList = $person['realisasi_days'] ?? [];
                        $totalRencana = $person['total_rencana'] ?? count($rencanaList);
                    @endphp
                    {{-- SUB-ROW 1: RENCANA --}}
                    <tr>
                        <td class="pair-top">{{ $person['no'] }}</td>
                        <td class="person-name pair-top">{{ $person['nama'] }}</td>
                        <td class="phone-cell pair-top">{{ $person['no_hp'] }}</td>
                        <td class="subrow-label">RENCANA</td>
                        @foreach($days as $day)
                            @php
                                $isMarked = in_array($day['day'], $rencanaList, true);
                            @endphp
                            @if($isMarked && $day['is_red'])
                                <td class="cell-piket-red">1</td>
                            @elseif($isMarked)
                                <td class="cell-rencana">1</td>
                            @elseif($day['is_red'])
                                <td class="cell-red-idle"></td>
                            @else
                                <td></td>
                            @endif
                        @endforeach
                        <td class="stat-cell pair-top">{{ $totalRencana }}</td>
                        <td class="stat-cell pair-top">{{ $person['target'] }}</td>
                        <td class="stat-cell pair-top">{{ $person['realisasi'] }}</td>
                        <td class="stat-cell pair-top">{{ $person['performance'] }}%</td>
                    </tr>

                    {{-- SUB-ROW 2: REALISASI --}}
                    <tr>
                        <td class="pair-bot"></td>
                        <td class="person-name pair-bot"></td>
                        <td class="phone-cell pair-bot"></td>
                        <td class="subrow-label">REALISASI</td>
                        @foreach($days as $day)
                            @php
                                $isReal = in_array($day['day'], $realisasiList, true);
                            @endphp
                            @if($isReal)
                                <td class="cell-realisasi">1</td>
                            @elseif($day['is_red'])
                                <td class="cell-red-idle"></td>
                            @else
                                <td></td>
                            @endif
                        @endforeach
                        <td class="stat-cell pair-bot"></td>
                        <td class="stat-cell pair-bot"></td>
                        <td class="stat-cell pair-bot"></td>
                        <td class="stat-cell pair-bot"></td>
                    </tr>
                @endforeach
            @empty
                <tr>
                    <td colspan="{{ count($days) + 8 }}" style="padding: 16px; text-align: center; color: #666;">
                        Belum ada personil yang dijadwalkan untuk periode ini.
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>

    @include('reports.partials.jadwal-signatures', ['unit' => $unit ?? null, 'division' => 'pdm'])
</body>
</html>
