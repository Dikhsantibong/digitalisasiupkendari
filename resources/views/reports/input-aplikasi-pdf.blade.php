@php
    /**
     * Laporan Input Data Aplikasi of every bagian (layout of the user, 2027-01-02):
     * per aplikasi a 1 on every day its data was input.
     *
     * @var string $title
     * @var string $kop
     * @var \App\Models\Unit $unit
     * @var string $monthName
     * @var int $year
     * @var int $daysInMonth
     * @var list<array{nama: string, days: list<int>, target: int, realisasi: int, kinerja: string}> $rows
     * @var string|null $logoLeft
     * @var string|null $logoRight
     * @var string|null $division  prints the signatures of that bagian (Logistik)
     */
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>{{ $title }} - {{ $unit->name }} - {{ $monthName }} {{ $year }}</title>
    <style>
        @page { size: A4 landscape; margin: 8mm 8mm 16mm 8mm; }
        * { box-sizing: border-box; }
        body { font-family: 'DejaVu Sans', Arial, Helvetica, sans-serif; font-size: 7px; color: #000; margin: 0; padding: 0; }
        .kop { width: 100%; border-collapse: collapse; border: 1.5px solid #000; margin-bottom: 6px; }
        .kop td { border: 1px solid #000; vertical-align: middle; text-align: center; }
        .kop .logo { width: 15%; padding: 4px; }
        .kop .logo img { max-height: 40px; max-width: 130px; }
        .kop .line { font-weight: bold; font-size: 9px; padding: 3px 6px; }
        .aplikasi { width: 100%; border-collapse: collapse; border: 1.5px solid #000; table-layout: fixed; }
        .aplikasi th, .aplikasi td { border: 1px solid #000; padding: 1px; text-align: center; vertical-align: middle; }
        .aplikasi th { background-color: #ed7d31; font-weight: bold; }
        .aplikasi td { height: 20px; }
        .aplikasi .nama { text-align: left; padding-left: 4px; word-wrap: break-word; }
    </style>
</head>
<body>
    <table class="kop">
        <tr>
            <td rowspan="3" class="logo">@if($logoLeft)<img src="{{ $logoLeft }}" alt="PLN Nusantara Power">@else PLN @endif</td>
            <td class="line">JASA PENDUKUNG TEKNIS 6 KIT</td>
            <td rowspan="3" class="logo">@if($logoRight)<img src="{{ $logoRight }}" alt="Mitra Karya Prima">@else MKP @endif</td>
        </tr>
        <tr><td class="line">LAPORAN PROJECT {{ strtoupper($unit->name) }}</td></tr>
        <tr><td class="line">{{ $kop }}</td></tr>
    </table>

    <table class="aplikasi">
        <thead>
            <tr>
                <th rowspan="2" style="width: 2.5%;">No</th>
                <th rowspan="2" style="width: 12%;">APLIKASI</th>
                <th colspan="{{ $daysInMonth }}">{{ strtoupper($monthName) }} {{ $year }}</th>
                <th rowspan="2" style="width: 5%;">TARGET</th>
                <th rowspan="2" style="width: 6%;">REALISASI</th>
                <th rowspan="2" style="width: 5.5%;">A. KINERJA</th>
            </tr>
            <tr>
                @for($day = 1; $day <= $daysInMonth; $day++)<th style="width: {{ round(69 / $daysInMonth, 3) }}%;">{{ $day }}</th>@endfor
            </tr>
        </thead>
        <tbody>
            @foreach($rows as $row)
                <tr>
                    <td>{{ $loop->iteration }}</td>
                    <td class="nama">{{ $row['nama'] }}</td>
                    @for($day = 1; $day <= $daysInMonth; $day++)<td>{{ in_array($day, $row['days'], true) ? '1' : '' }}</td>@endfor
                    <td>{{ $row['target'] }}</td>
                    <td>{{ $row['realisasi'] }}</td>
                    <td>{{ $row['kinerja'] }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
    @isset($division)
        @include('reports.partials.jadwal-signatures', ['unit' => $unit, 'division' => $division])
    @endisset
</body>
</html>
