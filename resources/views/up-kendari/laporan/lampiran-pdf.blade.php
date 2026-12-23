<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>{{ end($heading) }}</title>
    <style>
        @page { size: A4 portrait; margin: 10mm; }
        * { box-sizing: border-box; }
        body { font-family: 'DejaVu Sans', Arial, sans-serif; font-size: 8pt; color: #000; margin: 0; }
        table { border-collapse: collapse; width: 100%; }
        .kop td { vertical-align: middle; padding: 0 2px 8px; }
        .kop .logo { width: 120px; }
        .kop .judul { text-align: center; font-weight: bold; font-size: 9.5pt; line-height: 1.5; }
        .lampiran { margin-bottom: 10px; border: 1px solid #000; }
        .lampiran .nama { background-color: #D9E1F2; border-bottom: 1px solid #000; font-weight: bold; padding: 4px 6px; }
        .lampiran .rincian td { padding: 3px 6px 0; vertical-align: top; }
        .lampiran .rincian .label { width: 80px; }
        .lampiran .rincian .titik { width: 6px; padding: 3px 0 0; }
        .lampiran .foto { margin-top: 5px; table-layout: fixed; page-break-inside: avoid; }
        .lampiran .foto td { width: 50%; padding: 3px 6px 6px; text-align: center; vertical-align: top; }
        .lampiran .foto img { max-width: 320px; max-height: 230px; border: 1px solid #000; }
        .lampiran .berkas { padding: 4px 6px; font-style: italic; }
    </style>
</head>
<body>
    @include('up-kendari.project.kop')
    @foreach ($items as $item)
        <div class="lampiran">
            <div class="nama">{{ $loop->iteration }}. {{ $item['title'] }}</div>
            @if ($item['details'] !== [])
                <table class="rincian">
                    @foreach ($item['details'] as $label => $value)
                        <tr>
                            <td class="label">{{ $label }}</td>
                            <td class="titik">:</td>
                            <td>{!! nl2br(e($value)) !!}</td>
                        </tr>
                    @endforeach
                </table>
            @endif
            @foreach (array_chunk($item['photos'], 2) as $pair)
                <table class="foto">
                    <tr>
                        @foreach ($pair as $photo)
                            <td><img src="{{ $photo }}" alt="Foto {{ $item['title'] }}"></td>
                        @endforeach
                        @if (count($pair) === 1)
                            <td></td>
                        @endif
                    </tr>
                </table>
            @endforeach
            @foreach ($item['files'] as $file)
                <div class="berkas">Berkas {{ $file }} dilampirkan di halaman akhir laporan.</div>
            @endforeach
        </div>
    @endforeach
</body>
</html>
