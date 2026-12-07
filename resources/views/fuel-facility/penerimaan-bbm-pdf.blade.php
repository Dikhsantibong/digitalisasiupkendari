@php
    use App\Enums\FuelReceiptTransportMode;

    $isMobil = $mode === FuelReceiptTransportMode::Mobil;
    $kompartemen = $details['kompartemen'] ?? [[], [], []];
    $check = '<span style="font-family: \'DejaVu Sans\', sans-serif; font-size: 11px; font-weight: bold;">&#10003;</span>';
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>{{ $mode->formTitle() }} — {{ $receipt->unit?->name ?? 'Unit' }}</title>
    <style>
        @page {
            size: A4 portrait;
            margin: 10mm 12mm 10mm 12mm;
        }
        * {
            box-sizing: border-box;
        }
        body {
            font-family: 'DejaVu Sans', Arial, Helvetica, sans-serif;
            font-size: 9px;
            line-height: 1.2;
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
            margin-bottom: 6px;
        }
        .kop-table td {
            border: 1px solid #000;
            padding: 3px 6px;
            vertical-align: middle;
        }
        .kop-title {
            text-align: center;
            font-weight: bold;
            font-size: 10.5px;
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
        .form-table {
            border: 1.5px solid #000;
            table-layout: fixed;
        }
        .form-table th,
        .form-table td {
            border: 1px solid #000;
            padding: 3px 5px;
            vertical-align: middle;
            word-wrap: break-word;
        }
        .th-head {
            text-align: center;
            font-weight: bold;
            font-size: 9px;
            padding: 4px 5px;
        }
        .section-bar {
            text-align: center;
            font-weight: bold;
            font-size: 9.5px;
            padding: 4px 5px;
            letter-spacing: 0.3px;
        }
        .col-no {
            width: 24px;
            text-align: center;
        }
        .col-uraian {
            width: 158px;
            font-weight: bold;
            font-size: 8.5px;
        }
        .sub-head {
            text-align: center;
            font-size: 8px;
            font-weight: bold;
            padding: 2px 3px;
        }
        .check-cell {
            text-align: center;
            height: 22px;
            font-size: 9px;
        }
        .val-cell {
            text-align: center;
            height: 20px;
            font-size: 9px;
        }
        .sign-footer {
            width: 100%;
            margin-top: 10px;
            border-collapse: collapse;
        }
        .sign-footer td {
            border: none;
            vertical-align: top;
            text-align: center;
            font-size: 9px;
        }
        .sign-line {
            display: inline-block;
            min-width: 140px;
            border-bottom: 1px solid #000;
            padding-bottom: 2px;
            font-weight: bold;
            text-transform: uppercase;
        }
    </style>
</head>
<body>
    {{-- KOP DOKUMEN IMS --}}
    <table class="kop-table">
        <tr>
            <td rowspan="3" style="width: 20%; text-align: center;">
                @if(!empty($logo_pln))
                    <img src="{{ $logo_pln }}" alt="PLN Nusantara Power" style="max-height: 36px; max-width: 105px;">
                @else
                    <strong style="color: #0C7DBB;">PLN Nusantara Power</strong>
                @endif
            </td>
            <td class="kop-title" style="width: 52%;">PT PLN NUSANTARA POWER</td>
            <td rowspan="3" style="width: 28%; padding: 0;">
                <table class="kop-meta">
                    <tr>
                        <td style="width: 44%;">No. Dokumen</td>
                        <td>: {{ $receipt->no_dokumen ?: $mode->defaultDocumentNumber() }}</td>
                    </tr>
                    <tr>
                        <td>Revisi</td>
                        <td>: {{ $receipt->revisi ?: '-' }}</td>
                    </tr>
                    <tr>
                        <td>Tanggal</td>
                        <td>: {{ $receipt->tanggal_dokumen ?: '-' }}</td>
                    </tr>
                    <tr>
                        <td>Halaman</td>
                        <td>: {{ $receipt->halaman ?: '' }}</td>
                    </tr>
                </table>
            </td>
        </tr>
        <tr>
            <td class="kop-title">INTEGRATED MANAGEMENT SYSTEM</td>
        </tr>
        <tr>
            <td class="kop-title" style="font-size: 9.5px;">{{ $mode->formTitle() }}</td>
        </tr>
    </table>

    {{-- TABEL UTAMA FORMULIR --}}
    <table class="form-table">
        <colgroup>
            <col style="width: 4.5%;">
            <col style="width: 26.5%;">
            <col style="width: 11.5%;">
            <col style="width: 11.5%;">
            <col style="width: 11.5%;">
            <col style="width: 11.5%;">
            <col style="width: 11.5%;">
            <col style="width: 11.5%;">
        </colgroup>
        <thead>
            <tr>
                <th class="th-head">NO</th>
                <th class="th-head">URAIAN PEKERJAAN</th>
                <th class="th-head" colspan="6">KETERANGAN</th>
            </tr>
        </thead>
        <tbody>
            @if($isMobil)
                <tr>
                    <td class="col-no">1</td>
                    <td class="col-uraian">TANGGAL</td>
                    <td colspan="3">{{ $tanggal_display }}</td>
                    <td colspan="3"><strong>KETERLAMBATAN :</strong> {{ $receipt->keterlambatan ?: '' }}</td>
                </tr>
                <tr>
                    <td class="col-no">2</td>
                    <td class="col-uraian">JAM KELUAR DEPOT</td>
                    <td colspan="3">{{ $details['jam_keluar_depot'] ?? '' }}</td>
                    <td colspan="3"></td>
                </tr>
                <tr>
                    <td class="col-no">3</td>
                    <td class="col-uraian">JAM MASUK PLTD</td>
                    <td colspan="3">{{ $details['jam_masuk_pltd'] ?? '' }}</td>
                    <td colspan="3"></td>
                </tr>
                <tr>
                    <td class="col-no">4</td>
                    <td class="col-uraian">NO. POL. TRANSPORTIR</td>
                    <td colspan="6">{{ $details['no_pol_transportir'] ?? '' }}</td>
                </tr>
                <tr>
                    <td class="col-no">5</td>
                    <td class="col-uraian">NO. DELIVERY ORDER</td>
                    <td colspan="6">{{ $receipt->no_delivery_order ?: '' }}</td>
                </tr>
                <tr>
                    <td class="col-no">6</td>
                    <td class="col-uraian">VOLUME ANGKUT</td>
                    <td colspan="6">{{ $receipt->volume_angkut ?: '' }}</td>
                </tr>
                <tr>
                    <td class="col-no">7</td>
                    <td class="col-uraian">KODE GUDANG</td>
                    <td colspan="6">{{ $receipt->kode_gudang ?: '' }}</td>
                </tr>
                <tr>
                    <td class="col-no">8</td>
                    <td class="col-uraian">TANKI STORAGE</td>
                    <td colspan="6">{{ $receipt->tanki_storage ?: '' }}</td>
                </tr>
                <tr>
                    <td class="col-no">9</td>
                    <td class="col-uraian">TRANSPORTIR</td>
                    <td colspan="6">{{ $receipt->transportir ?: '' }}</td>
                </tr>

                <tr>
                    <td colspan="8" class="section-bar">CHECKLIST (&radic;)</td>
                </tr>

                <tr>
                    <td class="col-no">10</td>
                    <td class="col-uraian">NO. SEGEL</td>
                    <td colspan="6">{{ $details['no_segel'] ?? '' }}</td>
                </tr>

                <tr>
                    <td class="col-no" rowspan="3">11</td>
                    <td class="col-uraian" rowspan="3">KONDISI SEGEL</td>
                    <td colspan="2" style="height: 12px;"></td>
                    <td colspan="2" style="height: 12px;"></td>
                    <td colspan="2" style="height: 12px;"></td>
                </tr>
                <tr>
                    <td class="check-cell">@if(($kompartemen[0]['kondisi_segel'] ?? '') === 'normal'){!! $check !!}@endif</td>
                    <td class="check-cell">@if(($kompartemen[0]['kondisi_segel'] ?? '') === 'abnormal'){!! $check !!}@endif</td>
                    <td class="check-cell">@if(($kompartemen[1]['kondisi_segel'] ?? '') === 'normal'){!! $check !!}@endif</td>
                    <td class="check-cell">@if(($kompartemen[1]['kondisi_segel'] ?? '') === 'abnormal'){!! $check !!}@endif</td>
                    <td class="check-cell">@if(($kompartemen[2]['kondisi_segel'] ?? '') === 'normal'){!! $check !!}@endif</td>
                    <td class="check-cell">@if(($kompartemen[2]['kondisi_segel'] ?? '') === 'abnormal'){!! $check !!}@endif</td>
                </tr>
                <tr>
                    <td class="sub-head">NORMAL</td>
                    <td class="sub-head">ABNORMAL</td>
                    <td class="sub-head">NORMAL</td>
                    <td class="sub-head">ABNORMAL</td>
                    <td class="sub-head">NORMAL</td>
                    <td class="sub-head">ABNORMAL</td>
                </tr>

                <tr>
                    <td class="col-no" rowspan="3">12</td>
                    <td class="col-uraian" rowspan="3">SOUNDING TANGKI</td>
                    <td colspan="2" class="sub-head" style="font-style: italic;">mm</td>
                    <td colspan="2" class="sub-head" style="font-style: italic;">mm</td>
                    <td colspan="2" class="sub-head" style="font-style: italic;">mm</td>
                </tr>
                <tr>
                    <td class="val-cell">{{ $kompartemen[0]['sounding_depot'] ?? '' }}</td>
                    <td class="val-cell">{{ $kompartemen[0]['sounding_pltd'] ?? '' }}</td>
                    <td class="val-cell">{{ $kompartemen[1]['sounding_depot'] ?? '' }}</td>
                    <td class="val-cell">{{ $kompartemen[1]['sounding_pltd'] ?? '' }}</td>
                    <td class="val-cell">{{ $kompartemen[2]['sounding_depot'] ?? '' }}</td>
                    <td class="val-cell">{{ $kompartemen[2]['sounding_pltd'] ?? '' }}</td>
                </tr>
                <tr>
                    <td class="sub-head">DEPOT</td>
                    <td class="sub-head">PLTD</td>
                    <td class="sub-head">DEPOT</td>
                    <td class="sub-head">PLTD</td>
                    <td class="sub-head">DEPOT</td>
                    <td class="sub-head">PLTD</td>
                </tr>

                <tr>
                    <td class="col-no" rowspan="2">13</td>
                    <td class="col-uraian" rowspan="2">PEMERIKSAAN MUTU/WARNA DAN BAU BBM</td>
                    <td class="check-cell">@if(($kompartemen[0]['mutu_bbm'] ?? '') === 'normal'){!! $check !!}@endif</td>
                    <td class="check-cell">@if(in_array($kompartemen[0]['mutu_bbm'] ?? '', ['tidak_normal', 'rusak'], true)){!! $check !!}@endif</td>
                    <td class="check-cell">@if(($kompartemen[1]['mutu_bbm'] ?? '') === 'normal'){!! $check !!}@endif</td>
                    <td class="check-cell">@if(in_array($kompartemen[1]['mutu_bbm'] ?? '', ['tidak_normal', 'rusak'], true)){!! $check !!}@endif</td>
                    <td class="check-cell">@if(($kompartemen[2]['mutu_bbm'] ?? '') === 'normal'){!! $check !!}@endif</td>
                    <td class="check-cell">@if(in_array($kompartemen[2]['mutu_bbm'] ?? '', ['tidak_normal', 'rusak'], true)){!! $check !!}@endif</td>
                </tr>
                <tr>
                    <td class="sub-head">NORMAL</td>
                    <td class="sub-head">T. NORMAL</td>
                    <td class="sub-head">NORMAL</td>
                    <td class="sub-head">RUSAK</td>
                    <td class="sub-head">NORMAL</td>
                    <td class="sub-head">RUSAK</td>
                </tr>

                <tr>
                    <td colspan="8" class="section-bar">PENGUKURAN BERAT JENIS</td>
                </tr>
                <tr>
                    <td class="col-no" rowspan="2">14</td>
                    <td class="col-uraian">- TEMPERATUR</td>
                    <td colspan="6">{{ $receipt->temperatur ?: '' }}</td>
                </tr>
                <tr>
                    <td class="col-uraian">- DENSITY</td>
                    <td colspan="6">{{ $receipt->density ?: '' }}</td>
                </tr>

                <tr>
                    <td colspan="8" class="section-bar">UNLOADING</td>
                </tr>
                <tr>
                    <td class="col-no" rowspan="2">15</td>
                    <td class="col-uraian" rowspan="2">PEMBACAAN FLOWMETER (SEBELUM-SESUDAH/JIKA ADA)</td>
                    <td class="val-cell">{{ $kompartemen[0]['flowmeter_sebelum'] ?? '' }}</td>
                    <td class="val-cell">{{ $kompartemen[0]['flowmeter_sesudah'] ?? '' }}</td>
                    <td class="val-cell">{{ $kompartemen[1]['flowmeter_sebelum'] ?? '' }}</td>
                    <td class="val-cell">{{ $kompartemen[1]['flowmeter_sesudah'] ?? '' }}</td>
                    <td class="val-cell">{{ $kompartemen[2]['flowmeter_sebelum'] ?? '' }}</td>
                    <td class="val-cell">{{ $kompartemen[2]['flowmeter_sesudah'] ?? '' }}</td>
                </tr>
                <tr>
                    <td class="sub-head">SEBELUM</td>
                    <td class="sub-head">SESUDAH</td>
                    <td class="sub-head">SEBELUM</td>
                    <td class="sub-head">SESUDAH</td>
                    <td class="sub-head">SEBELUM</td>
                    <td class="sub-head">SESUDAH</td>
                </tr>

                <tr>
                    <td class="col-no" rowspan="3">16</td>
                    <td class="col-uraian" rowspan="3">KONDISI TANGKI MOBIL</td>
                    <td colspan="2" style="height: 12px;"></td>
                    <td colspan="2" style="height: 12px;"></td>
                    <td colspan="2" style="height: 12px;"></td>
                </tr>
                <tr>
                    <td class="check-cell">@if(($kompartemen[0]['kondisi_tangki'] ?? '') === 'kosong'){!! $check !!}@endif</td>
                    <td class="check-cell">@if(($kompartemen[0]['kondisi_tangki'] ?? '') === 'tidak_kosong'){!! $check !!}@endif</td>
                    <td class="check-cell">@if(($kompartemen[1]['kondisi_tangki'] ?? '') === 'kosong'){!! $check !!}@endif</td>
                    <td class="check-cell">@if(($kompartemen[1]['kondisi_tangki'] ?? '') === 'tidak_kosong'){!! $check !!}@endif</td>
                    <td class="check-cell">@if(($kompartemen[2]['kondisi_tangki'] ?? '') === 'kosong'){!! $check !!}@endif</td>
                    <td class="check-cell">@if(($kompartemen[2]['kondisi_tangki'] ?? '') === 'tidak_kosong'){!! $check !!}@endif</td>
                </tr>
                <tr>
                    <td class="sub-head">KOSONG</td>
                    <td class="sub-head">T. KOSONG</td>
                    <td class="sub-head">KOSONG</td>
                    <td class="sub-head">T. KOSONG</td>
                    <td class="sub-head">KOSONG</td>
                    <td class="sub-head">T. KOSONG</td>
                </tr>
            @else
                <tr>
                    <td class="col-no">1</td>
                    <td class="col-uraian">TANGGAL</td>
                    <td colspan="3">{{ $tanggal_display }}</td>
                    <td colspan="3"><strong>KETERLAMBATAN :</strong> {{ $receipt->keterlambatan ?: '' }}</td>
                </tr>
                <tr>
                    <td class="col-no">2</td>
                    <td class="col-uraian">TANGGAL DATANG</td>
                    <td colspan="3">{{ $details['tanggal_datang'] ?? '' }}</td>
                    <td colspan="3"></td>
                </tr>
                <tr>
                    <td class="col-no">3</td>
                    <td class="col-uraian">TANGGAL KELUAR</td>
                    <td colspan="3">{{ $details['tanggal_keluar'] ?? '' }}</td>
                    <td colspan="3"></td>
                </tr>
                <tr>
                    <td class="col-no">4</td>
                    <td class="col-uraian">NO BL</td>
                    <td colspan="6">{{ $details['no_bl'] ?? '' }}</td>
                </tr>
                <tr>
                    <td class="col-no">5</td>
                    <td class="col-uraian">NO. DELIVERY ORDER</td>
                    <td colspan="6">{{ $receipt->no_delivery_order ?: '' }}</td>
                </tr>
                <tr>
                    <td class="col-no">6</td>
                    <td class="col-uraian">ISI MUATAN</td>
                    <td colspan="6">{{ $receipt->volume_angkut ?: '' }}</td>
                </tr>
                <tr>
                    <td class="col-no">7</td>
                    <td class="col-uraian">KODE GUDANG</td>
                    <td colspan="6">{{ $receipt->kode_gudang ?: '' }}</td>
                </tr>

                <tr>
                    <td colspan="8" class="section-bar">CHECKLIST (&radic;)</td>
                </tr>

                <tr>
                    <td class="col-no" rowspan="3">8</td>
                    <td class="col-uraian" rowspan="3">SOUNDING TANGKI CARGO (PORTSIDE)</td>
                    <td colspan="2" class="sub-head" style="font-style: italic;">mm</td>
                    <td colspan="2" class="sub-head" style="font-style: italic;">mm</td>
                    <td colspan="2" class="sub-head" style="font-style: italic;">mm</td>
                </tr>
                <tr>
                    <td colspan="2" class="val-cell">{{ $kompartemen[0]['portside_mm'] ?? '' }}</td>
                    <td colspan="2" class="val-cell">{{ $kompartemen[1]['portside_mm'] ?? '' }}</td>
                    <td colspan="2" class="val-cell">{{ $kompartemen[2]['portside_mm'] ?? '' }}</td>
                </tr>
                <tr>
                    <td class="sub-head">@if(($kompartemen[0]['portside_status'] ?? '') === 'sesuai'){!! $check !!} @endif SESUAI</td>
                    <td class="sub-head">@if(($kompartemen[0]['portside_status'] ?? '') === 'tidak_sesuai'){!! $check !!} @endif T. SESUAI</td>
                    <td class="sub-head">@if(($kompartemen[1]['portside_status'] ?? '') === 'sesuai'){!! $check !!} @endif SESUAI</td>
                    <td class="sub-head">@if(($kompartemen[1]['portside_status'] ?? '') === 'tidak_sesuai'){!! $check !!} @endif T. SESUAI</td>
                    <td class="sub-head">@if(($kompartemen[2]['portside_status'] ?? '') === 'sesuai'){!! $check !!} @endif SESUAI</td>
                    <td class="sub-head">@if(($kompartemen[2]['portside_status'] ?? '') === 'tidak_sesuai'){!! $check !!} @endif T. SESUAI</td>
                </tr>

                <tr>
                    <td class="col-no" rowspan="3">9</td>
                    <td class="col-uraian" rowspan="3">SOUNDING TANGKI CARGO (STARBOARD)</td>
                    <td colspan="2" class="sub-head" style="font-style: italic;">mm</td>
                    <td colspan="2" class="sub-head" style="font-style: italic;">mm</td>
                    <td colspan="2" class="sub-head" style="font-style: italic;">mm</td>
                </tr>
                <tr>
                    <td colspan="2" class="val-cell">{{ $kompartemen[0]['starboard_mm'] ?? '' }}</td>
                    <td colspan="2" class="val-cell">{{ $kompartemen[1]['starboard_mm'] ?? '' }}</td>
                    <td colspan="2" class="val-cell">{{ $kompartemen[2]['starboard_mm'] ?? '' }}</td>
                </tr>
                <tr>
                    <td class="sub-head">@if(($kompartemen[0]['starboard_status'] ?? '') === 'sesuai'){!! $check !!} @endif SESUAI</td>
                    <td class="sub-head">@if(($kompartemen[0]['starboard_status'] ?? '') === 'tidak_sesuai'){!! $check !!} @endif T. SESUAI</td>
                    <td class="sub-head">@if(($kompartemen[1]['starboard_status'] ?? '') === 'sesuai'){!! $check !!} @endif SESUAI</td>
                    <td class="sub-head">@if(($kompartemen[1]['starboard_status'] ?? '') === 'tidak_sesuai'){!! $check !!} @endif T. SESUAI</td>
                    <td class="sub-head">@if(($kompartemen[2]['starboard_status'] ?? '') === 'sesuai'){!! $check !!} @endif SESUAI</td>
                    <td class="sub-head">@if(($kompartemen[2]['starboard_status'] ?? '') === 'tidak_sesuai'){!! $check !!} @endif T. SESUAI</td>
                </tr>

                <tr>
                    <td class="col-no">10</td>
                    <td class="col-uraian">SOUNDING TANGKI BUNKER</td>
                    <td class="val-cell">{{ $kompartemen[0]['bunker_sebelum'] ?? '' }}</td>
                    <td class="val-cell">{{ $kompartemen[0]['bunker_sesudah'] ?? '' }}</td>
                    <td class="val-cell">{{ $kompartemen[1]['bunker_sebelum'] ?? '' }}</td>
                    <td class="val-cell">{{ $kompartemen[1]['bunker_sesudah'] ?? '' }}</td>
                    <td class="val-cell">{{ $kompartemen[2]['bunker_sebelum'] ?? '' }}</td>
                    <td class="val-cell">{{ $kompartemen[2]['bunker_sesudah'] ?? '' }}</td>
                </tr>

                <tr>
                    <td class="col-no" rowspan="2">11</td>
                    <td class="col-uraian" rowspan="2">PEMERIKSAAN MUTU/WARNA DAN BAU BBM</td>
                    <td class="check-cell">@if(($kompartemen[0]['mutu_bbm'] ?? '') === 'normal'){!! $check !!}@endif</td>
                    <td class="check-cell">@if(in_array($kompartemen[0]['mutu_bbm'] ?? '', ['tidak_normal', 'rusak'], true)){!! $check !!}@endif</td>
                    <td class="check-cell">@if(($kompartemen[1]['mutu_bbm'] ?? '') === 'normal'){!! $check !!}@endif</td>
                    <td class="check-cell">@if(in_array($kompartemen[1]['mutu_bbm'] ?? '', ['tidak_normal', 'rusak'], true)){!! $check !!}@endif</td>
                    <td class="check-cell">@if(($kompartemen[2]['mutu_bbm'] ?? '') === 'normal'){!! $check !!}@endif</td>
                    <td class="check-cell">@if(in_array($kompartemen[2]['mutu_bbm'] ?? '', ['tidak_normal', 'rusak'], true)){!! $check !!}@endif</td>
                </tr>
                <tr>
                    <td class="sub-head">NORMAL</td>
                    <td class="sub-head">T. NORMAL</td>
                    <td class="sub-head">NORMAL</td>
                    <td class="sub-head">RUSAK</td>
                    <td class="sub-head">NORMAL</td>
                    <td class="sub-head">RUSAK</td>
                </tr>

                <tr>
                    <td colspan="8" class="section-bar">PENGUKURAN BERAT JENIS</td>
                </tr>
                <tr>
                    <td class="col-no" rowspan="2">12</td>
                    <td class="col-uraian">- TEMPERATUR</td>
                    <td colspan="6">{{ $receipt->temperatur ?: '' }}</td>
                </tr>
                <tr>
                    <td class="col-uraian">- DENSITY</td>
                    <td colspan="6">{{ $receipt->density ?: '' }}</td>
                </tr>

                <tr>
                    <td colspan="8" class="section-bar">UNLOADING</td>
                </tr>
                <tr>
                    <td class="col-no" rowspan="2">13</td>
                    <td class="col-uraian" rowspan="2">PEMBACAAN FLOWMETER (SEBELUM-SESUDAH/JIKA ADA)</td>
                    <td class="val-cell">{{ $kompartemen[0]['flowmeter_sebelum'] ?? '' }}</td>
                    <td class="val-cell">{{ $kompartemen[0]['flowmeter_sesudah'] ?? '' }}</td>
                    <td class="val-cell">{{ $kompartemen[1]['flowmeter_sebelum'] ?? '' }}</td>
                    <td class="val-cell">{{ $kompartemen[1]['flowmeter_sesudah'] ?? '' }}</td>
                    <td class="val-cell">{{ $kompartemen[2]['flowmeter_sebelum'] ?? '' }}</td>
                    <td class="val-cell">{{ $kompartemen[2]['flowmeter_sesudah'] ?? '' }}</td>
                </tr>
                <tr>
                    <td class="sub-head">SEBELUM</td>
                    <td class="sub-head">SESUDAH</td>
                    <td class="sub-head">SEBELUM</td>
                    <td class="sub-head">SESUDAH</td>
                    <td class="sub-head">SEBELUM</td>
                    <td class="sub-head">SESUDAH</td>
                </tr>

                <tr>
                    <td class="col-no" rowspan="3">14</td>
                    <td class="col-uraian" rowspan="3">KONDISI TANGKI</td>
                    <td colspan="2" style="height: 12px;"></td>
                    <td colspan="2" style="height: 12px;"></td>
                    <td colspan="2" style="height: 12px;"></td>
                </tr>
                <tr>
                    <td class="check-cell">@if(($kompartemen[0]['kondisi_tangki'] ?? '') === 'kosong'){!! $check !!}@endif</td>
                    <td class="check-cell">@if(($kompartemen[0]['kondisi_tangki'] ?? '') === 'tidak_kosong'){!! $check !!}@endif</td>
                    <td class="check-cell">@if(($kompartemen[1]['kondisi_tangki'] ?? '') === 'kosong'){!! $check !!}@endif</td>
                    <td class="check-cell">@if(($kompartemen[1]['kondisi_tangki'] ?? '') === 'tidak_kosong'){!! $check !!}@endif</td>
                    <td class="check-cell">@if(($kompartemen[2]['kondisi_tangki'] ?? '') === 'kosong'){!! $check !!}@endif</td>
                    <td class="check-cell">@if(($kompartemen[2]['kondisi_tangki'] ?? '') === 'tidak_kosong'){!! $check !!}@endif</td>
                </tr>
                <tr>
                    <td class="sub-head">KOSONG</td>
                    <td class="sub-head">T. KOSONG</td>
                    <td class="sub-head">KOSONG</td>
                    <td class="sub-head">T. KOSONG</td>
                    <td class="sub-head">KOSONG</td>
                    <td class="sub-head">T. KOSONG</td>
                </tr>
            @endif
        </tbody>
    </table>

    {{-- PENANDA TANGAN: KIRI TRANSPORTIR, KANAN BAWAH PETUGAS PENERIMA (TTD BARCODE) --}}
    <table class="sign-footer">
        <tr>
            <td style="width: 45%;">
                <div>&nbsp;</div>
                <div style="height: 62px;">&nbsp;</div>
                <div class="sign-line">{{ $receipt->nama_transportir ?: '....................' }}</div>
                <div style="margin-top: 2px; font-weight: bold;">TRANSPORTIR</div>
            </td>
            <td style="width: 10%;"></td>
            <td style="width: 45%;">
                <div style="font-weight: bold;">
                    {{ strtoupper($receipt->lokasi_ttd ?: 'KENDARI') }}, {{ $tanggal_ttd_display }}
                </div>
                @include('reports.partials.signature-mark', ['signer' => $petugas_signer, 'height' => 62, 'qrSize' => 54])
                <div class="sign-line">{{ $receipt->nama_petugas_penerima ?: '....................' }}</div>
                <div style="margin-top: 2px; font-weight: bold;">PETUGAS PENERIMA</div>
            </td>
        </tr>
    </table>
</body>
</html>
