<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Jadwal Pelaksanaan 5S5R PdM - {{ $unit->name }} - {{ $month_name }} {{ $year }}</title>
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
            font-size: 7.5px;
            color: #000;
            background: #fff;
            margin: 0;
            padding: 0;
        }
        .header-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 6px;
        }
        .header-table td {
            vertical-align: middle;
        }
        .logo-box-left {
            width: 140px;
            text-align: left;
        }
        .logo-box-left img {
            max-height: 42px;
            max-width: 130px;
        }
        .logo-box-right {
            width: 140px;
            text-align: right;
        }
        .logo-box-right img {
            max-height: 42px;
            max-width: 130px;
        }
        .title-box {
            text-align: center;
            padding: 0 8px;
        }
        .title-box .sub1 {
            font-size: 9.5px;
            font-weight: bold;
            line-height: 1.25;
            text-transform: uppercase;
        }
        .title-box .sub2 {
            font-size: 8.5px;
            font-weight: bold;
            line-height: 1.25;
            margin-top: 1px;
            text-transform: uppercase;
        }
        .title-box .sub3 {
            font-size: 9px;
            font-weight: bold;
            line-height: 1.25;
            margin-top: 2px;
            text-transform: uppercase;
        }

        .data-table {
            width: 100%;
            border-collapse: collapse;
            border: 1.5px solid #000;
            margin-top: 6px;
            table-layout: fixed;
        }
        .data-table th,
        .data-table td {
            border: 1px solid #000;
            padding: 2px 0.5px;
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
        .th-orange {
            background-color: #ed7d31 !important;
            color: #ffffff !important;
            font-weight: bold;
            font-size: 7px;
        }
        .th-day {
            font-size: 6.5px;
            font-weight: bold;
        }
        /* Minggu / Sabtu / libur: solid red cells, red day names (user, 2026-12-11). */
        .td-day-red {
            background-color: #ff0000 !important;
        }
        .cell-rencana {
            background-color: #fef3c7 !important;
            color: #92400e !important;
            font-weight: bold;
            font-size: 8.5px;
        }
        .cell-realisasi {
            background-color: #bbf7d0 !important;
            color: #14532d !important;
            font-weight: bold;
            font-size: 8.5px;
        }
        .th-day-red {
            color: #ff0000 !important;
        }
        .text-left {
            text-align: left !important;
        }
        .text-center {
            text-align: center !important;
        }
        .text-red {
            color: #dc2626 !important;
            font-weight: bold;
        }
        .fw-bold {
            font-weight: bold;
        }

        .sign-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 16px;
        }
        .sign-table td {
            width: 33.33%;
            text-align: center;
            vertical-align: top;
            padding: 4px 10px;
            font-size: 8px;
            border: none;
        }
        .sign-space {
            height: 48px;
            margin: 4px 0;
            display: block;
        }
        .sign-img {
            max-height: 48px;
            max-width: 130px;
            margin: 0 auto;
            display: block;
        }
    </style>
</head>
<body>

    @php
        $daysInMonth = count($days);
    @endphp

    {{-- KOP SURAT / HEADER RESMI --}}
    <table class="header-table">
        <tr>
            <td class="logo-box-left">
                @if (!empty($logoLeft))
                    <img src="{{ $logoLeft }}" alt="PLN Nusantara Power">
                @else
                    <div style="font-size: 13px; font-weight: bold; color: #008080;">PLN</div>
                    <div style="font-size: 8px; font-weight: bold; color: #005a9c;">Nusantara Power</div>
                @endif
            </td>
            <td class="title-box">
                <div class="sub1">JASA PENDUKUNG TEKNIS UP KENDARI 11 SITE &amp; 6 SITE -KIT</div>
                <div class="sub2">LAPORAN PROJECT SENTRAL PLTD/PLTG/PLTM {{ strtoupper($unit->name) }}</div>
                <div class="sub3">JADWAL PELAKSANAAN 5S5R PdM Pembangkit - {{ strtoupper($month_name) }} {{ $year }}</div>
            </td>
            <td class="logo-box-right">
                @if (!empty($logoRight))
                    <img src="{{ $logoRight }}" alt="MKP Mitra Karya Prima">
                @else
                    <div style="font-size: 13px; font-weight: bold; color: #005a9c;">MKP</div>
                    <div style="font-size: 6.5px; font-weight: bold; color: #e30613;">MITRA KARYA PRIMA</div>
                @endif
            </td>
        </tr>
    </table>

    {{-- DATA TABLE JADWAL PELAKSANAAN 5S5R --}}
    @php
        $dayBudget = 61.5;
        $eachDay = round($dayBudget / max(1, $daysInMonth), 3);
        $dayAcc = 0.0;
    @endphp
    <table class="data-table">
        <colgroup>
            <col style="width: 16%;">
            <col style="width: 7.5%;">
            @foreach ($days as $d)
                @php
                    $dw = $loop->last ? round($dayBudget - $dayAcc, 3) : $eachDay;
                    $dayAcc += $dw;
                @endphp
                <col style="width: {{ $dw }}%;">
            @endforeach
            <col style="width: 3.8%;">
            <col style="width: 3.6%;">
            <col style="width: 3.8%;">
            <col style="width: 3.8%;">
        </colgroup>
        <thead>
            <tr>
                <th rowspan="2" class="th-orange">PELAKSANA</th>
                <th rowspan="2" class="th-orange">RENCANA / REALISASI</th>
                @foreach ($days as $d)
                    <th class="th-orange th-day {{ $d['is_red'] ? 'th-day-red' : '' }}">
                        {{ $d['dow'] }}
                    </th>
                @endforeach
                <th rowspan="2" class="th-orange">RENCANA</th>
                <th rowspan="2" class="th-orange">TARGET</th>
                <th rowspan="2" class="th-orange">REALISASI</th>
                <th rowspan="2" class="th-orange">A. KINERJA</th>
            </tr>
            <tr>
                @foreach ($days as $d)
                    <th class="th-orange th-day {{ $d['is_red'] ? 'th-day-red' : '' }}">
                        {{ $d['day'] }}
                    </th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $r)
                @php
                    $rencanaArr = is_array($r->rencana) ? $r->rencana : [];
                    $realisasiArr = is_array($r->realisasi) ? $r->realisasi : [];
                    $totalRencana = count($rencanaArr);
                    $totalRealisasi = count($realisasiArr);
                    $target = (int) ($r->target ?? 4);
                    $kinerja = $target > 0 ? round(($totalRealisasi / $target) * 100) : 0;
                @endphp

                {{-- SUB-ROW 1: RENCANA --}}
                <tr>
                    <td class="text-center fw-bold pair-top">
                        {{ $r->uraian }}
                    </td>

                    {{-- Label RENCANA --}}
                    <td class="text-center fw-bold" style="font-size: 6.5px; background-color: #fafafa;">
                        RENCANA
                    </td>

                    {{-- Days for RENCANA --}}
                    @foreach ($days as $d)
                        @php
                            $isMarked = in_array($d['day'], $rencanaArr, true);
                        @endphp
                        <td class="{{ $isMarked ? 'cell-rencana' : ($d['is_red'] ? 'td-day-red' : '') }}">
                            {{ $isMarked ? '1' : '' }}
                        </td>
                    @endforeach

                    {{-- Summary Columns --}}
                    <td class="text-center fw-bold pair-top">
                        {{ $totalRencana }}
                    </td>
                    <td class="text-center text-red pair-top">
                        {{ $target }}
                    </td>
                    <td class="text-center fw-bold pair-top">
                        {{ $totalRealisasi }}
                    </td>
                    <td class="text-center fw-bold pair-top">
                        {{ $kinerja }}%
                    </td>
                </tr>

                {{-- SUB-ROW 2: REALISASI --}}
                <tr>
                    <td class="text-center fw-bold pair-bot"></td>

                    {{-- Label REALISASI --}}
                    <td class="text-center fw-bold" style="font-size: 6.5px; background-color: #fafafa;">
                        REALISASI
                    </td>

                    {{-- Days for REALISASI --}}
                    @foreach ($days as $d)
                        @php
                            $isMarked = in_array($d['day'], $realisasiArr, true);
                        @endphp
                        <td class="{{ $isMarked ? 'cell-realisasi' : ($d['is_red'] ? 'td-day-red' : '') }}">
                            {{ $isMarked ? '1' : '' }}
                        </td>
                    @endforeach

                    <td class="text-center fw-bold pair-bot"></td>
                    <td class="text-center text-red pair-bot"></td>
                    <td class="text-center fw-bold pair-bot"></td>
                    <td class="text-center fw-bold pair-bot"></td>
                </tr>
            @empty
                <tr>
                    <td colspan="{{ 2 + $daysInMonth + 4 }}" style="padding: 14px; text-align: center;">
                        Belum ada data jadwal pelaksanaan 5S5R untuk periode ini.
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>

    {{-- LEMBAR PENGESAHAN (3 KOLOM TANDA TANGAN) --}}
    <table class="sign-table">
        <tr>
            {{-- Jadwal (user, 2026-12-16): Project Leader kiri, Koordinator kanan — tanpa Mengetahui TL. --}}

            {{-- KOLOM TENGAH: MENYETUJUI --}}
            <td>
                <div>Menyetujui,</div>
                <div style="font-weight: bold; margin-top: 1px;">
                    {{ $meta?->disetujui_jabatan ?: 'Project Leader' }}
                </div>
                <div class="sign-space">
                    @if (!empty($signatureDisetujui))
                        <img src="{{ $signatureDisetujui }}" class="sign-img" alt="TTD Menyetujui">
                    @else
                        &nbsp;
                    @endif
                </div>
                <div style="font-weight: bold; text-decoration: underline;">
                    {{ $meta?->disetujui_nama ?: '..........................................' }}
                </div>
            </td>

            {{-- KOLOM KANAN: DIBUAT OLEH --}}
            <td>
                <div>Dibuat oleh,</div>
                <div style="font-weight: bold; margin-top: 1px;">
                    {{ \App\Enums\EmployeePosition::signerText($meta?->dibuat_jabatan ?: 'Koordinator Pemeliharaan') }}
                </div>
                <div class="sign-space">
                    @if (!empty($signatureDibuat))
                        <img src="{{ $signatureDibuat }}" class="sign-img" alt="TTD Dibuat">
                    @else
                        &nbsp;
                    @endif
                </div>
                <div style="font-weight: bold; text-decoration: underline;">
                    {{ $meta?->dibuat_nama ?: '..........................................' }}
                </div>
            </td>
        </tr>
    </table>

</body>
</html>
