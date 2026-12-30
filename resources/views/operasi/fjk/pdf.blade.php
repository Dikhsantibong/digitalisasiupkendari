{{--
    FJK — Realisasi Jam Kerja Bulanan Mesin Pembangkit (user, 2026-12-22), the
    field sheet: per mesin a JK | JSMO pair of columns, months Januari–Desember
    (filled up to the month), the footer JSI / JSB / JK rata-rata, the last
    TO / SO / MO and the legend. Params: $unit, $month, $year, $columns
    (App\Services\Operasi\FjkSheet::build()), $manager, $signed_on.
--}}
@php
    $fmt = fn (?float $value, int $decimals = 2): string => $value === null ? '' : ($value == 0.0 ? '-' : number_format($value, $decimals, ',', '.'));
    $monthName = strtoupper(\App\Support\Indonesian::monthName($month));
    $months = range(1, 12);
    $label = fn (string $field): string => match ($field) {
        'no_sektor' => 'NO SEKTOR',
        'no_sentral' => 'NO SENTRAL',
        'no_unit' => 'UNIT',
    };
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>FJK Mesin {{ $year }} - {{ $unit->name }}</title>
    <style>
        @page { size: A4 landscape; margin: 9mm 9mm; }
        body { font-family: Arial, Helvetica, sans-serif; font-size: 7.5px; color: #000; margin: 0; }
        table { border-collapse: collapse; width: 100%; }
        .title { text-align: center; font-weight: bold; font-size: 11px; line-height: 1.4; margin: 2px 0 6px; }
        .sheet th, .sheet td { border: 0.6px solid #000; padding: 1.5px 3px; }
        .sheet th { background: #163a5f; color: #ffffff; text-align: center; font-size: 7px; }
        .sheet td { text-align: right; }
        .sheet td.l { text-align: left; font-weight: bold; white-space: nowrap; }
        .sheet td.c { text-align: center; }
        .sheet tr.open td { background: #fef9c3; font-weight: bold; text-align: center; }
        .sheet tr.sum td { background: #fde68a; font-weight: bold; }
        .legend td { border: 0; padding: 1px 3px; font-size: 7.5px; vertical-align: top; }
        .sign { text-align: center; font-size: 8px; }
    </style>
</head>
<body>
    @include('operasi.partials.kop-pengusahaan', ['unit' => $unit])

    {{-- More mesin than fit on the page go on in a next table. --}}
    @php $parts = \App\Support\PrintColumns::split($columns, 12); @endphp
    @foreach ($parts as $columns)
    <div class="title"@if (! $loop->first) style="page-break-before: always;"@endif>REALISASI JAM KERJA BULANAN MESIN PEMBANGKIT<br>{{ strtoupper($unit->name) }}@include('operasi.partials.lanjutan-mesin', ['parts' => $parts, 'part' => $columns])<br>BULAN {{ $monthName }} {{ $year }}</div>

    @if ($columns === [])
        <p>Belum ada mesin aktif di Data Master unit ini.</p>
    @else
        <table class="sheet">
            <tbody>
                @foreach (['no_sektor', 'no_sentral'] as $field)
                    <tr>
                        <td class="l">{{ $label($field) }}</td>
                        @foreach ($columns as $column)
                            <td class="c" colspan="2">{{ $column[$field] }}</td>
                        @endforeach
                    </tr>
                @endforeach
                <tr>
                    <td class="l">MERK</td>
                    @foreach ($columns as $column)
                        <td class="c" colspan="2">{{ strtoupper((string) ($column['machine']['merk'] ?? '')) }}</td>
                    @endforeach
                </tr>
                <tr>
                    <td class="l">UNIT</td>
                    @foreach ($columns as $column)
                        <td class="c" colspan="2">{{ $column['no_unit'] !== '' ? $column['no_unit'] : $column['machine']['name'] }}</td>
                    @endforeach
                </tr>
                <tr>
                    <td class="l">TIPE</td>
                    @foreach ($columns as $column)
                        <td class="c" colspan="2">{{ $column['machine']['type'] }}</td>
                    @endforeach
                </tr>
                @foreach (['jsmo_awal' => 'JSMO', 'jsi_awal' => 'JSI', 'jsb_awal' => 'JSB'] as $field => $name)
                    <tr class="open">
                        <td class="l">{{ $name }} 1 JAN {{ $year }}</td>
                        @foreach ($columns as $column)
                            <td colspan="2">{{ $fmt($column['openings'][$field]) }}</td>
                        @endforeach
                    </tr>
                @endforeach
                <tr>
                    <th>BULAN</th>
                    @foreach ($columns as $column)
                        <th>JK</th>
                        <th>JSMO</th>
                    @endforeach
                </tr>
                @foreach ($months as $m)
                    <tr>
                        <td class="l" style="text-align: center;">{{ strtoupper(\App\Support\Indonesian::monthName($m)) }}</td>
                        @foreach ($columns as $column)
                            <td>{{ $m <= $month ? $fmt($column['jk'][$m] ?? 0) : '' }}</td>
                            <td>{{ $m <= $month ? $fmt($column['jsmo'][$m] ?? 0) : '' }}</td>
                        @endforeach
                    </tr>
                @endforeach
                <tr class="sum">
                    <td class="l">JSI s.d. {{ $monthName }} {{ $year }}</td>
                    @foreach ($columns as $column)
                        <td colspan="2">{{ $fmt($column['closing']['jsi']) }}</td>
                    @endforeach
                </tr>
                <tr>
                    <td class="l">JSB s.d. {{ $monthName }} {{ $year }}</td>
                    @foreach ($columns as $column)
                        <td colspan="2" style="font-weight: bold;">{{ $fmt($column['closing']['jsb'], 0) }}</td>
                    @endforeach
                </tr>
                <tr>
                    <td class="l">JK RATA-RATA {{ $year }}</td>
                    @foreach ($columns as $column)
                        <td colspan="2" style="font-weight: bold;">{{ $fmt($column['jk_rata'], 0) }}</td>
                    @endforeach
                </tr>
                <tr>
                    <th>REALISASI</th>
                    @foreach ($columns as $column)
                        <th>BL/TH</th>
                        <th>JSMO</th>
                    @endforeach
                </tr>
                @foreach (\App\Services\Operasi\FjkSheet::EVENTS as $event)
                    <tr>
                        <td class="l" style="text-align: center;">{{ strtoupper($event) }}</td>
                        @foreach ($columns as $column)
                            <td class="c">{{ \App\Services\Operasi\FjkSheet::monthYear($column['events'][$event]['bulan']) }}</td>
                            <td>{{ $column['events'][$event]['jsmo'] === null ? '' : $fmt($column['events'][$event]['jsmo']) }}</td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
    @endforeach

    @if ($columns !== [])
        <table style="margin-top: 6px;">
            <tr>
                <td style="width: 70%; vertical-align: top; border: 0;">
                    <table class="legend">
                        <tr><td style="width: 9%;"><b>JK</b></td><td>: JAM KERJA RATA-RATA</td></tr>
                        <tr><td><b>JSI</b></td><td>: JAM SETELAH INSPECTION / OVERHAUL TERAKHIR — setelah TO, SO, MO, JSI dihitung dari 0 (nol) kembali</td></tr>
                        <tr><td><b>JSMO</b></td><td>: JAM SETELAH MO TERAKHIR — setelah MO, JSMO dihitung dari 0 (nol) kembali</td></tr>
                        <tr><td><b>JSB</b></td><td>: JAM SEJAK MESIN BEROPERASI</td></tr>
                    </table>
                </td>
                <td class="sign" style="border: 0;">
                    Kendari, {{ $signed_on->locale('id')->translatedFormat('d F Y') }}<br>
                    <strong>MANAJER</strong><br><br><br><br>
                    <strong><u>{{ $manager ? strtoupper($manager) : '................................' }}</u></strong>
                </td>
            </tr>
        </table>
    @endif
</body>
</html>
