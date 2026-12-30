@php
    $rowCount = max(12, count($rows));
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Formulir Rekap Penerimaan BBM — {{ $unit->name }}</title>
    <style>
        @page {
            size: A4 landscape;
            margin: 10mm 12mm 10mm 12mm;
        }
        * {
            box-sizing: border-box;
        }
        body {
            font-family: 'DejaVu Sans', Arial, Helvetica, sans-serif;
            font-size: 9px;
            line-height: 1.25;
            color: #000;
            background: #fff;
            margin: 0;
            padding: 0;
        }
        table {
            width: 100%;
            border-collapse: collapse;
        }
        .kop-table {
            border: 1.5px solid #000;
            margin-bottom: 10px;
        }
        .kop-table td {
            border: 1px solid #000;
            padding: 3px 6px;
            vertical-align: middle;
        }
        .kop-title {
            text-align: center;
            font-weight: bold;
            font-size: 11px;
            letter-spacing: 0.2px;
        }
        .kop-meta {
            width: 100%;
            border-collapse: collapse;
        }
        .kop-meta td {
            border: none;
            border-bottom: 1px solid #000;
            padding: 2px 4px;
            font-size: 8.5px;
        }
        .kop-meta tr:last-child td {
            border-bottom: none;
        }
        .rekap-table {
            border: 1.5px solid #000;
            table-layout: fixed;
        }
        .rekap-table th,
        .rekap-table td {
            border: 1px solid #000;
            padding: 4px 5px;
            vertical-align: middle;
            word-wrap: break-word;
        }
        .rekap-table th {
            text-align: center;
            font-weight: bold;
            font-size: 8.5px;
            text-transform: uppercase;
            background: #163a5f;
            color: #ffffff;
        }
        .filter-note {
            margin: 0 0 6px 0;
            font-size: 8px;
            color: #334155;
            font-style: italic;
        }
        .rekap-table td {
            height: 36px;
            font-size: 8.5px;
        }
        .col-no {
            text-align: center;
            font-weight: bold;
        }
        .col-center {
            text-align: center;
        }
        .col-ttd {
            text-align: center;
            padding: 2px !important;
        }
    </style>
</head>
<body>
    {{-- KOP DOKUMEN IMS --}}
    <table class="kop-table">
        <tr>
            <td rowspan="3" style="width: 19%; text-align: center;">
                @if(!empty($logo_pln))
                    <img src="{{ $logo_pln }}" alt="PLN Nusantara Power" style="max-height: 40px; max-width: 130px;">
                @else
                    <strong style="color: #0C7DBB;">PLN Nusantara Power</strong>
                @endif
            </td>
            <td class="kop-title" style="width: 57%;">PT PLN NUSANTARA POWER</td>
            <td rowspan="3" style="width: 24%; padding: 0;">
                <table class="kop-meta">
                    <tr>
                        <td style="width: 42%;">No. Dokum</td>
                        <td>: {{ $rekap['document_number'] }}</td>
                    </tr>
                    <tr>
                        <td>Revisi</td>
                        <td>: {{ $rekap['revisi'] }}</td>
                    </tr>
                    <tr>
                        <td>Tanggal</td>
                        <td>: {{ $rekap['tanggal_dokumen'] }}</td>
                    </tr>
                    <tr>
                        <td>Halaman</td>
                        <td>: {{ $rekap['halaman'] }}</td>
                    </tr>
                </table>
            </td>
        </tr>
        <tr>
            <td class="kop-title">INTEGRATED MANAGEMENT SYSTEM</td>
        </tr>
        <tr>
            <td class="kop-title" style="font-size: 11px;">FORMULIR REKAP PENERIMAAN BBM</td>
        </tr>
    </table>

    @if(!empty($filter_note))
        <div class="filter-note">{{ $filter_note }}</div>
    @endif

    {{-- TABEL REKAP PENERIMAAN BBM --}}
    <table class="rekap-table">
        <colgroup>
            <col style="width: 3.5%;">
            <col style="width: 12.5%;">
            <col style="width: 12%;">
            <col style="width: 12%;">
            <col style="width: 9.5%;">
            <col style="width: 11%;">
            <col style="width: 8%;">
            <col style="width: 11.5%;">
            <col style="width: 7%;">
            <col style="width: 13%;">
        </colgroup>
        <thead>
            <tr>
                <th rowspan="2">NO</th>
                <th rowspan="2">UNIT</th>
                <th rowspan="2">TRANSPORTIR LAUT</th>
                <th rowspan="2">TRANSPORTIR</th>
                <th rowspan="2">NO. POLISI</th>
                <th rowspan="2">NO DO/BL</th>
                <th rowspan="2">JAM</th>
                <th colspan="2">PENERIMA</th>
                <th rowspan="2">KETERANGAN VOLUME (LITER)</th>
            </tr>
            <tr>
                <th>NAMA</th>
                <th>TTD</th>
            </tr>
        </thead>
        <tbody>
            @for($i = 0; $i < $rowCount; $i++)
                @php($row = $rows[$i] ?? null)
                <tr>
                    <td class="col-no">{{ $i + 1 }}</td>
                    <td>{{ $row['unit'] ?? '' }}</td>
                    <td>{{ $row['transportir_laut'] ?? '' }}</td>
                    <td>{{ $row['transportir'] ?? '' }}</td>
                    <td class="col-center">{{ $row['no_polisi'] ?? '' }}</td>
                    <td class="col-center">{{ $row['no_do_bl'] ?? '' }}</td>
                    <td class="col-center">{{ $row['jam'] ?? '' }}</td>
                    <td>{{ $row['penerima_nama'] ?? '' }}</td>
                    <td class="col-ttd">
                        @if(!empty($row['penerima_qr']))
                            <a href="{{ $row['penerima_verify_url'] }}" target="_blank" rel="noopener" style="display:inline-block; line-height:1;">
                                <img src="{{ $row['penerima_qr'] }}" alt="TTD Barcode" width="32" height="32" style="width:32px; height:32px; display:block; border:none;">
                            </a>
                        @endif
                    </td>
                    <td class="col-center">{{ $row['volume_liter'] ?? '' }}</td>
                </tr>
            @endfor
        </tbody>
    </table>
</body>
</html>
