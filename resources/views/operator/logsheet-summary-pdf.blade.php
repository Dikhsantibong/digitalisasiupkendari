{{-- Halaman Rekapitulasi (A4 landscape) Gabungan / Periode Logsheet Operator. --}}
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Rekapitulasi Logsheet Operator - {{ $unit->name }}</title>
    <style>
        @page { size: A4 landscape; margin: 10mm 10mm 14mm 10mm; }
        body { font-family: 'DejaVu Sans', Arial, sans-serif; font-size: 8.5px; color: #111; margin: 0; }
        table { border-collapse: collapse; width: 100%; }
        .head td { vertical-align: middle; }
        .head img { max-height: 32px; max-width: 130px; }
        .title { text-align: center; font-weight: bold; font-size: 13px; letter-spacing: 0.2px; }
        .sub { text-align: center; font-size: 9px; padding-top: 2px; color: #333; }
        .kpi { margin: 8px 0 10px 0; }
        .kpi td { border: 1px solid #94a3b8; padding: 4px 8px; background: #f8fafc; font-size: 8.5px; width: 25%; }
        .kpi .label { font-size: 7.5px; color: #475569; text-transform: uppercase; display: block; }
        .kpi .val { font-size: 10.5px; font-weight: bold; color: #0f172a; }
        .grid th, .grid td { border: 1px solid #334155; padding: 3px 5px; }
        .grid th { background: #163a5f; color: #ffffff; font-weight: bold; font-size: 8px; text-align: center; }
        .grid td { font-size: 8px; }
        .c { text-align: center; }
        .r { text-align: right; }
        .empty-box { border: 1px dashed #94a3b8; background: #f8fafc; padding: 20px; text-align: center; font-size: 10px; color: #475569; margin-top: 12px; }
    </style>
</head>
<body>
    <table class="head">
        <tr>
            <td style="width: 20%;">@if($logoLeft)<img src="{{ $logoLeft }}" alt="PLN Nusantara Power">@endif</td>
            <td>
                <div class="title">REKAPITULASI LOGSHEET OPERATOR {{ strtoupper($unit->name) }}</div>
                <div class="sub">Periode: <b>{{ $meta['period_label'] }}</b> · Cakupan Mesin: <b>{{ $meta['machine_label'] }}</b></div>
            </td>
            <td style="width: 20%; text-align: right;">@if($logoRight)<img src="{{ $logoRight }}" alt="Mitra Karya Prima">@endif</td>
        </tr>
    </table>

    <table class="kpi">
        <tr>
            <td><span class="label">Periode</span><span class="val">{{ $meta['period_label'] }} ({{ $meta['total_days'] }} hari)</span></td>
            <td><span class="label">Mesin Tercakup</span><span class="val">{{ $meta['total_machines'] }} mesin</span></td>
            <td><span class="label">Total Lembar</span><span class="val">{{ $meta['total_entries'] }} lembar</span></td>
            <td><span class="label">Total Jam Terisi</span><span class="val">{{ $meta['total_filled_slots'] }} slot</span></td>
        </tr>
    </table>

    @if(!empty($meta['empty']) || empty($summary))
        <div class="empty-box">
            Tidak ada data logsheet terisi maupun status non-OPS pada periode dan cakupan mesin yang dipilih.
        </div>
    @else
        <table class="grid">
            <thead>
                <tr>
                    <th style="width: 28px;">No</th>
                    <th style="width: 72px;">Tanggal</th>
                    <th>Mesin</th>
                    <th style="width: 48px;">Shift</th>
                    <th style="width: 140px;">Status Mesin</th>
                    <th>Operator / Penginput</th>
                    <th style="width: 68px;">Lembar Terisi</th>
                    <th style="width: 72px;">Slot Jam Terisi</th>
                    <th style="width: 74px;">Beban Puncak</th>
                    <th style="width: 82px;">kWh Akhir</th>
                </tr>
            </thead>
            <tbody>
                @foreach($summary as $idx => $item)
                    <tr>
                        <td class="c">{{ $idx + 1 }}</td>
                        <td class="c">{{ $item['date_label'] }}</td>
                        <td><b>{{ $item['engine'] }}</b></td>
                        <td class="c">{{ $item['shift'] }}</td>
                        <td>
                            @if($item['machine_status_code'] !== '')<b>{{ $item['machine_status_code'] }}</b> — @endif{{ $item['machine_status_label'] }}
                            @if(!empty($item['machine_status_note']))
                                ({{ $item['machine_status_note'] }})
                            @endif
                        </td>
                        <td>{{ $item['operator_name'] }}</td>
                        <td class="c">{{ $item['sheets_filled'] }} / {{ $item['sheets_total'] }}</td>
                        <td class="c">{{ $item['slots_filled'] }} / {{ $item['slots_total'] }}</td>
                        <td class="r">{{ $item['peak_load'] !== null ? $item['peak_load'].' kW' : '-' }}</td>
                        <td class="r">{{ $item['kwh_last'] !== null ? $item['kwh_last'].' kWh' : '-' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</body>
</html>
