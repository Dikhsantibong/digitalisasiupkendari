{{--
    Paper of every lembar of the Project Leader (user, 2026-12-24): the kop of
    the user's format, then the table of the lembar. Printed on its own and
    embedded in the Laporan Koordinator Project / Integritas
    (ProjectLeaderDocumentBuilder).

    @var string $orientation  portrait | landscape
    @var list<string> $lines  the kop lines, the title of the lembar last
    @var string|null $kopColor  background of the kop
    @var bool $signed  whether the Project Leader signs below the table
--}}
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>{{ end($lines) }} - {{ $unit->name }} - {{ $period }}</title>
    <style>
        @page { size: A4 {{ $orientation }}; margin: 9mm 8mm; }
        * { box-sizing: border-box; }
        body { font-family: 'DejaVu Sans', Arial, sans-serif; font-size: 7pt; color: #000; margin: 0; }
        table { border-collapse: collapse; }
        .kop { width: 100%; border: 1.2px solid #000; margin-bottom: 6px; background-color: {{ $kopColor ?? '#ffffff' }}; }
        .kop td { border: none; vertical-align: middle; text-align: center; padding: 5px 6px; }
        .kop .logo { width: 19%; }
        .kop .logo img { max-height: 36px; max-width: 128px; }
        .kop .baris { font-weight: bold; font-size: 8.5pt; line-height: 1.3; }
        .kop .judul { font-size: 9.5pt; }
        .periode { font-weight: bold; font-size: 8pt; margin: 0 0 4px; }
        .data { width: 100%; }
        .data th, .data td { border: 1px solid #000; padding: 3px 4px; vertical-align: middle; line-height: 1.2; }
        .data th { font-weight: bold; text-align: center; }
        .data .c { text-align: center; }
        .data .b { font-weight: bold; }
        .kaki { width: 100%; margin-top: 10px; page-break-inside: avoid; }
        .kaki td { border: none; vertical-align: top; padding: 0; }
        .kaki .ttd { width: 38%; text-align: center; font-size: 8pt; }
        @yield('styles')
    </style>
</head>
<body>
    <table class="kop">
        <tr>
            <td class="logo">@if ($logoLeft)<img src="{{ $logoLeft }}" alt="PLN Nusantara Power">@endif</td>
            <td>
                @foreach ($lines as $line)
                    <div class="baris {{ $loop->last ? 'judul' : '' }}">{{ $line }}</div>
                @endforeach
            </td>
            <td class="logo">@if ($logoRight)<img src="{{ $logoRight }}" alt="Mitra Karya Prima">@endif</td>
        </tr>
    </table>
    @yield('content')
    @if ($signed ?? false)
        <table class="kaki">
            <tr>
                <td>@yield('counts')</td>
                <td class="ttd">
                    <div>{{ $placeAndDate }}</div>
                    {!! $signature !!}
                </td>
            </tr>
        </table>
    @endif
</body>
</html>
