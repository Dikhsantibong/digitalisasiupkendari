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
            font-size: 7.5px;
        }
        .data-table th, .data-table td {
            border: 1px solid #000;
            padding: 2.5px 2px;
            text-align: center;
            vertical-align: middle;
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
            padding-left: 6px !important;
            font-weight: bold;
            text-transform: uppercase;
            white-space: nowrap;
        }
        .subrow-label {
            font-size: 6.5px;
            font-weight: bold;
            background-color: #fafafa;
            white-space: nowrap;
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

    <table class="data-table">
        <thead>
            <tr>
                <th rowspan="2" style="width: 24px;">No.</th>
                <th rowspan="2" style="width: 120px;">Nama</th>
                <th rowspan="2" style="width: 82px;">No. Hp</th>
                <th rowspan="2" style="width: 58px;">RENCANA / REALISASI</th>
                <th colspan="{{ count($days) }}">{{ $monthName }} {{ $year }}</th>
                <th rowspan="2" style="width: 44px;">RENCANA</th>
                <th rowspan="2" style="width: 38px;">TARGET</th>
                <th rowspan="2" style="width: 46px;">REALISASI</th>
                <th rowspan="2" style="width: 50px;">A. KINERJA</th>
            </tr>
            <tr>
                @foreach($days as $day)
                    <th class="{{ $day['is_red'] ? 'th-day-red' : '' }}" style="width: 15px; padding: 2px 0;">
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
                        <td rowspan="2">{{ $person['no'] }}</td>
                        <td rowspan="2" class="person-name">{{ $person['nama'] }}</td>
                        <td rowspan="2" class="phone-cell">{{ $person['no_hp'] }}</td>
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
                        <td rowspan="2" class="stat-cell">{{ $totalRencana }}</td>
                        <td rowspan="2" class="stat-cell">{{ $person['target'] }}</td>
                        <td rowspan="2" class="stat-cell">{{ $person['realisasi'] }}</td>
                        <td rowspan="2" class="stat-cell">{{ $person['performance'] }}%</td>
                    </tr>

                    {{-- SUB-ROW 2: REALISASI --}}
                    <tr>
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
