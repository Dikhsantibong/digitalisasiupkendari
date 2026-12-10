<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Laporan Permit to Work Pembangkit - {{ $unit->name }} - {{ $monthName }} {{ $year }}</title>
    <style>
        @page {
            size: A4 portrait;
            margin: 8mm;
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
            padding: 4px;
        }
        .logo-box-left img {
            max-height: 44px;
            max-width: 120px;
        }
        .logo-box-right {
            width: 130px;
            text-align: center;
            padding: 4px;
        }
        .logo-box-right img {
            max-height: 44px;
            max-width: 120px;
        }
        .title-box {
            text-align: center;
            padding: 4px 6px;
        }
        .title-box h1 {
            margin: 0;
            font-size: 10px;
            font-weight: bold;
            line-height: 1.25;
            text-transform: uppercase;
        }
        .title-box h2 {
            margin: 2px 0 0 0;
            font-size: 9.5px;
            font-weight: bold;
            line-height: 1.25;
            text-transform: uppercase;
        }
        .title-box h3 {
            margin: 2px 0 0 0;
            font-size: 10px;
            font-weight: bold;
            line-height: 1.25;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        .section-header {
            width: 100%;
            background-color: #ea7315;
            color: #000;
            font-weight: bold;
            font-size: 10px;
            text-align: center;
            padding: 4.5px 0;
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
            padding: 3px 5px;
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
        .font-bold {
            font-weight: bold;
        }
        .eviden img {
            max-width: 68px;
            max-height: 48px;
            display: block;
            margin: 0 auto;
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
                <h3>LAPORAN PERMIT TO WORK PEMBANGKIT</h3>
                <div style="font-size: 8px; font-weight: normal; margin-top: 2px;">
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
        LAPORAN PTW PEMBANGKIT
    </div>

    <table class="data-table">
        <thead>
            <tr>
                <th rowspan="2" style="width: 28px;">NO</th>
                <th rowspan="2">URAIAN</th>
                <th rowspan="2" style="width: 75px;">TANGGAL</th>
                <th colspan="2">STATUS</th>
                <th rowspan="2" style="width: 78px;">EVIDEN FOTO</th>
            </tr>
            <tr>
                <th style="width: 50px;">OPEN</th>
                <th style="width: 50px;">CLOSE</th>
            </tr>
        </thead>
        <tbody>
            @foreach($rows as $row)
                <tr>
                    <td class="text-center font-bold">{{ $row['no_urut'] }}</td>
                    <td>{{ $row['uraian'] }}</td>
                    <td class="text-center">{{ $row['tanggal'] }}</td>
                    <td class="text-center font-bold">{{ $row['open'] }}</td>
                    <td class="text-center font-bold">{{ $row['close'] }}</td>
                    <td class="text-center eviden">
                        @if(!empty($row['eviden_url']))
                            <img src="{{ $row['eviden_url'] }}" alt="Eviden PTW {{ $row['no_urut'] }}">
                        @endif
                    </td>
                </tr>
            @endforeach
            <tr style="background-color: #f9f9f9;" class="font-bold">
                <td colspan="3" class="text-center font-bold">TOTAL</td>
                <td class="text-center">{{ $totalOpen }}</td>
                <td class="text-center">{{ $totalClose }}</td>
                <td class="text-center">{{ ($totalEviden ?? 0) > 0 ? $totalEviden.' foto' : '' }}</td>
            </tr>
        </tbody>
    </table>

</body>
</html>
