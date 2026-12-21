{{--
    Executive Summary of the Laporan Operasi (user, 2026-12-22), A4 landscape.
    Built by App\Services\Operasi\OperasiPengusahaanBook::executivePage():
    page 1 = KPI tiles + Produksi Energi Harian + Komposisi Jam Mesin,
    page 2 = the other charts + Ringkasan Arah Data. Charts are Chart3d PNGs
    (alt "Grafik …"); each carries its key figures as text.
    Params: $unit, $period_label, $page, $kpis, $charts, $insights.
--}}
@php
    $pageCharts = $page === 1 ? array_slice($charts, 0, 2) : array_slice($charts, 2);
    $rows = array_chunk($pageCharts, 2);
    $tone = [
        'success' => ['#ecfdf5', '#047857'],
        'danger' => ['#fef2f2', '#b91c1c'],
        'warning' => ['#fffbeb', '#b45309'],
        'info' => ['#eff6ff', '#1d4ed8'],
        'neutral' => ['#f8fafc', '#475569'],
    ];
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Executive Summary - {{ $unit->name }}</title>
    <style>
        @page { size: A4 landscape; margin: 9mm 10mm; }
        body { font-family: 'DejaVu Sans', Arial, Helvetica, sans-serif; font-size: 8px; color: #0f172a; margin: 0; }
        table { border-collapse: collapse; width: 100%; }
        .title { text-align: center; font-weight: bold; font-size: 13px; letter-spacing: 0.4px; color: #0b2545; margin: 2px 0 1px; }
        .subtitle { text-align: center; font-size: 8.5px; color: #475569; margin-bottom: 7px; }
        .kpis td.kpi { width: 20%; border: 0.6px solid #cbd5e1; padding: 5px 7px; vertical-align: top; background: #f8fafc; }
        .kpis td.gap { width: 6px; border: 0; padding: 0; }
        .kpi .label { font-size: 7.5px; color: #475569; text-transform: uppercase; letter-spacing: 0.3px; }
        .kpi .value { font-size: 14px; font-weight: bold; color: #0b2545; margin: 2px 0 1px; }
        .kpi .prev { font-size: 7.5px; color: #64748b; }
        .kpi .trend { font-size: 7.5px; font-weight: bold; margin-top: 2px; }
        .charts { margin-top: 7px; }
        .charts td.chart { width: 50%; border: 0.6px solid #cbd5e1; padding: 5px 6px 6px; vertical-align: top; }
        .charts td.gap { width: 8px; border: 0; padding: 0; }
        .chart .head { font-size: 9.5px; font-weight: bold; color: #0b2545; }
        .chart .kind { font-size: 7px; font-weight: normal; color: #64748b; text-transform: uppercase; letter-spacing: 0.3px; }
        .chart img { width: 100%; height: auto; display: block; margin: 3px 0 4px; }
        .chart ul { margin: 0; padding-left: 11px; }
        .chart li { font-size: 7.8px; line-height: 1.4; }
        .notes { font-size: 7.8px; }
        .notes .head { font-size: 9.5px; font-weight: bold; color: #0b2545; margin-bottom: 4px; }
        .notes .line { padding: 3px 6px; margin-bottom: 3px; border-left: 2.5px solid; line-height: 1.4; }
    </style>
</head>
<body>
    @include('operasi.partials.kop-pengusahaan', ['unit' => $unit])

    <div class="title">EXECUTIVE SUMMARY LAPORAN OPERASI</div>
    <div class="subtitle">{{ strtoupper($unit->name) }} &bull; BULAN {{ $period_label }}{{ $page === 2 ? ' (LANJUTAN)' : '' }}</div>

    @if ($page === 1)
        <table class="kpis">
            <tr>
                @foreach ($kpis as $index => $kpi)
                    @if ($index > 0)
                        <td class="gap"></td>
                    @endif
                    <td class="kpi">
                        <div class="label">{{ $kpi['label'] }}</div>
                        <div class="value">{{ $kpi['value'] }}</div>
                        <div class="prev">Bulan lalu: {{ $kpi['previous'] }}</div>
                        @php
                            $trendColor = match ($kpi['assessment']) {
                                'membaik' => '#047857',
                                'memburuk' => '#b91c1c',
                                default => '#475569',
                            };
                        @endphp
                        <div class="trend" style="color: {{ $trendColor }};">
                            @if ($kpi['trend'] === null)
                                Belum ada pembanding
                            @elseif ($kpi['trend'] === 'tetap')
                                Stabil
                            @else
                                {{ ucfirst($kpi['trend']) }} {{ number_format(abs((float) $kpi['delta']), 1, ',', '.') }}% &bull; {{ $kpi['assessment'] }}
                            @endif
                        </div>
                    </td>
                @endforeach
            </tr>
        </table>
    @endif

    <table class="charts">
        @foreach ($rows as $row)
            <tr>
                @foreach ($row as $index => $chart)
                    @if ($index > 0)
                        <td class="gap"></td>
                    @endif
                    <td class="chart">
                        <div class="head">{{ $chart['title'] }} <span class="kind">&bull; {{ $chart['kind'] }}</span></div>
                        <img src="{{ $chart['image'] }}" alt="Grafik {{ $chart['title'] }}">
                        <ul>
                            @foreach ($chart['facts'] as $fact)
                                <li>{{ $fact }}</li>
                            @endforeach
                        </ul>
                    </td>
                @endforeach
                @if (count($row) === 1)
                    <td class="gap"></td>
                    <td class="chart notes">
                        <div class="head">Ringkasan Arah Data</div>
                        @foreach ($insights as $insight)
                            @php([$bg, $fg] = $tone[$insight['tone']] ?? $tone['neutral'])
                            <div class="line" style="background: {{ $bg }}; border-left-color: {{ $fg }};">{{ $insight['text'] }}</div>
                        @endforeach
                    </td>
                @endif
            </tr>
            @if (! $loop->last)
                <tr><td colspan="3" style="height: 7px; border: 0;"></td></tr>
            @endif
        @endforeach
    </table>
</body>
</html>
