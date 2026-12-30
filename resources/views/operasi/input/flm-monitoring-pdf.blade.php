@php
    /**
     * PDF (A4 landscape, like the paper form) of the Operasi input
     * "Monitoring FLM".
     *
     * @var \App\Models\Unit $unit
     * @var string $periodLabel
     * @var list<array{no_urut: int, mesin: string, tanggal: string|null, masalah: string, kondisi_awal: list<string>, kondisi_akhir: string, catatan: string, status: string}> $rows
     * @var array<string, string> $kondisiAwal
     * @var array<string, string> $photos eviden column => label
     * @var string|null $logoLeft
     * @var string|null $logoRight
     */
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Monitoring FLM - {{ $unit->name }} - {{ $periodLabel }}</title>
    <style>
        @page { size: A4 landscape; margin: 10mm 10mm 16mm 10mm; }
        * { box-sizing: border-box; }
        body { font-family: 'DejaVu Sans', Arial, sans-serif; font-size: 8px; color: #000; margin: 0; }
        .kop { width: 100%; border-collapse: collapse; }
        .kop td { vertical-align: middle; text-align: center; }
        .kop .logo { width: 170px; }
        .kop .logo img { max-height: 46px; max-width: 150px; }
        .kop .lines { font-weight: bold; font-size: 10px; line-height: 1.5; }
        .period { font-weight: bold; font-size: 9px; margin: 6px 0 3px 0; }
        table.grid { width: 100%; border-collapse: collapse; }
        table.grid th, table.grid td { border: 1px solid #000; padding: 2px 3px; vertical-align: middle; }
        table.grid th { background: #9dd9f3; font-weight: bold; text-align: center; }
        table.grid td { height: 16px; }
        .c { text-align: center; }
        .b { font-weight: bold; }
        .cell-check { background: #bbf7d0; color: #14532d; font-weight: bold; font-size: 10.5px; line-height: 1; }
        .eviden img { max-width: 64px; max-height: 48px; }
    </style>
</head>
<body>
    <table class="kop">
        <tr>
            <td class="logo">@if($logoLeft)<img src="{{ $logoLeft }}" alt="PLN Nusantara Power">@endif</td>
            <td class="lines">
                JASA PENDUKUNG TEKNIS 6 SITE<br>
                {{ strtoupper($unit->name) }}<br>
                LAPORAN PROJECT<br>
                MONITORING FLM
            </td>
            <td class="logo">@if($logoRight)<img src="{{ $logoRight }}" alt="Mitra Karya Prima">@endif</td>
        </tr>
    </table>

    <div class="period">PRIODE : {{ $periodLabel }}</div>

    @php
        // Column widths as a share of the page width (the px are the design
        // ratios), so the Eviden columns never run past the right margin.
        $widthTotal = 22 + 110 + 90 + 140 + 58 * count($kondisiAwal) + 80 + 130 + 42 + 70 * count($photos);
        $w = fn (int $px): string => round($px / $widthTotal * 100, 3).'%';
    @endphp
    <table class="grid" style="table-layout: fixed;">
        <thead>
            <tr>
                <th rowspan="2" style="width: {{ $w(22) }};">No</th>
                <th rowspan="2" style="width: {{ $w(110) }};">Mesin / Peralatan</th>
                <th rowspan="2" style="width: {{ $w(90) }};">Tanggal</th>
                <th rowspan="2" style="width: {{ $w(140) }};">Masalah Awal yg ditemukan</th>
                <th colspan="{{ count($kondisiAwal) }}">Tindakan</th>
                <th rowspan="2" style="width: {{ $w(80) }};">Kondisi Akhir</th>
                <th rowspan="2" style="width: {{ $w(130) }};">Catatan FLM</th>
                <th rowspan="2" style="width: {{ $w(42) }};">Status</th>
                <th colspan="{{ count($photos) }}">Eviden</th>
            </tr>
            <tr>
                @foreach($kondisiAwal as $label)
                    <th style="width: {{ $w(58) }};">{{ $label }}</th>
                @endforeach
                @foreach($photos as $label)
                    <th style="width: {{ $w(70) }};">{{ $label }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @foreach($rows as $row)
                @php $filled = $row['mesin'] !== '' || $row['masalah'] !== '' || $row['tanggal']; @endphp
                <tr>
                    <td class="c">{{ $row['no_urut'] }}</td>
                    <td>{{ $row['mesin'] }}</td>
                    <td class="c">{{ $row['tanggal'] ? \App\Support\Indonesian::longDate(\Illuminate\Support\Carbon::parse($row['tanggal'])) : '' }}</td>
                    <td>{{ $row['masalah'] }}</td>
                    @foreach(array_keys($kondisiAwal) as $key)
                        @php $isChecked = in_array($key, $row['kondisi_awal'], true); @endphp
                        <td class="c b {{ $isChecked ? 'cell-check' : '' }}">{{ $isChecked ? '✓' : '' }}</td>
                    @endforeach
                    <td class="c">{{ $row['kondisi_akhir'] }}</td>
                    <td>{{ $row['catatan'] }}</td>
                    <td class="c b">{{ $filled ? strtoupper($row['status']) : '' }}</td>
                    @foreach(array_keys($photos) as $column)
                        <td class="c eviden">@if($row[$column.'_url'] ?? null)<img src="{{ $row[$column.'_url'] }}" alt="{{ $photos[$column] }}">@endif</td>
                    @endforeach
                </tr>
            @endforeach
        </tbody>
    </table>
</body>
</html>
