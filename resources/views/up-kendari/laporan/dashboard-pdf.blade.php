<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Dashboard Statistik UP Kendari</title>
    <style>
        @page { size: A4 landscape; margin: 10mm; }
        * { box-sizing: border-box; }
        body { font-family: 'DejaVu Sans', Arial, sans-serif; font-size: 8pt; color: #000; margin: 0; }
        table { border-collapse: collapse; width: 100%; }
        .kop td { vertical-align: middle; padding: 0 2px 6px; }
        .kop .logo { width: 150px; }
        .kop .judul { text-align: center; font-weight: bold; font-size: 10pt; line-height: 1.5; }
        .periode { font-weight: bold; font-size: 8pt; margin-bottom: 2px; }
        .grafik { table-layout: fixed; page-break-inside: avoid; }
        .grafik td { padding: 2px 3px; vertical-align: top; width: 50%; }
        .grafik td.kelompok { font-weight: bold; font-size: 9pt; padding: 6px 3px 2px; border-bottom: 1px solid #000; }
        .grafik img { width: 100%; display: block; }
        .kosong { border: 1px solid #94a3b8; padding: 8px; text-align: center; }
    </style>
</head>
<body>
    @include('up-kendari.project.kop')
    <div class="periode">{{ mb_strtoupper($period) }}. Hasil ukur memakai pengukuran terakhir tiap pembangkit di semester ini.</div>
    @foreach ($sections as $section)
        @forelse (array_chunk($section['charts'], 2) as $pair)
            <table class="grafik">
                @if ($loop->first)
                    <tr><td class="kelompok" colspan="2">{{ $section['title'] }}</td></tr>
                @endif
                <tr>
                    @foreach ($pair as $chart)
                        <td><img src="{{ $chart }}" alt="Grafik {{ $section['title'] }}"></td>
                    @endforeach
                    @if (count($pair) === 1)
                        <td></td>
                    @endif
                </tr>
            </table>
        @empty
            <table class="grafik">
                <tr><td class="kelompok" colspan="2">{{ $section['title'] }}</td></tr>
                <tr><td colspan="2"><div class="kosong">Belum ada data pada semester ini.</div></td></tr>
            </table>
        @endforelse
    @endforeach
</body>
</html>
