<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Data Teknis UP Kendari</title>
    <style>
        @page { size: A4 landscape; margin: 10mm; }
        * { box-sizing: border-box; }
        body { font-family: 'DejaVu Sans', Arial, sans-serif; font-size: 7.5pt; color: #000; margin: 0; }
        table { border-collapse: collapse; width: 100%; }
        .kop td { vertical-align: middle; padding: 0 2px 8px; }
        .kop .logo { width: 150px; }
        .kop .judul { text-align: center; font-weight: bold; font-size: 10pt; line-height: 1.5; }
        .data { table-layout: fixed; }
        .data th { border: 1px solid #000; background-color: #D9E1F2; padding: 5px 4px; text-align: center; font-size: 7.5pt; }
        .data td.sel { border: 1px solid #000; padding: 3px 4px; text-align: center; vertical-align: middle; }
        .data td.isi-spek { border: 1px solid #000; padding: 0; vertical-align: top; }
        .data tr.alat { page-break-inside: avoid; }
        .spek .judul-spek { font-weight: bold; padding: 2px 4px; border-bottom: 1px solid #000; }
        .spek .nama-spek { width: 30%; padding: 1.5px 4px; border-right: 1px solid #000; border-bottom: 1px dotted #000; vertical-align: middle; font-style: italic; }
        .spek .baris-spek { padding: 1.5px 4px; border-bottom: 1px dotted #000; font-style: italic; line-height: 1.35; }
        .spek tr.akhir td { border-bottom: none; }
        .foto-alat { max-width: 96%; max-height: 110px; margin: 2px 0; }
        .kosong { border: 1px solid #000; text-align: center; padding: 12px; }
    </style>
</head>
<body>
    @include('up-kendari.project.kop')
    <table class="data">
        <thead>
            <tr>
                <th style="width:4%;">NO</th>
                <th style="width:10%;">AREA/ UNIT</th>
                <th style="width:12%;">NAMA PERALATAN</th>
                <th style="width:42%;">SPESIFIKASI</th>
                <th style="width:11%;">TYPE/ MODEL</th>
                <th style="width:8%;">KETERANGAN</th>
                <th style="width:13%;">DOKUMENTASI ALAT</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($tools as $tool)
                <tr class="alat">
                    <td class="sel">{{ $loop->iteration }}</td>
                    <td class="sel">{{ $tool['area'] }}</td>
                    <td class="sel">{{ $tool['nama'] }}</td>
                    <td class="isi-spek">
                        @if ($tool['specs']['judul'] !== '' || $tool['specs']['items'] !== [])
                            <table class="spek">
                                @if ($tool['specs']['judul'] !== '')
                                    <tr><td class="judul-spek" colspan="2">{{ $tool['specs']['judul'] }}</td></tr>
                                @endif
                                @foreach ($tool['specs']['items'] as $item)
                                    <tr @class(['akhir' => $loop->last])>
                                        <td class="nama-spek">{{ $item['label'] }}</td>
                                        <td class="baris-spek">{!! nl2br(e($item['isi'])) !!}</td>
                                    </tr>
                                @endforeach
                            </table>
                        @endif
                    </td>
                    <td class="sel">{{ $tool['tipe'] }}</td>
                    <td class="sel">{{ $tool['keterangan'] }}</td>
                    <td class="sel">
                        @foreach ($tool['photos'] as $photo)
                            <img class="foto-alat" src="{{ $photo }}" alt="Dokumentasi {{ $tool['nama'] }}">
                        @endforeach
                    </td>
                </tr>
            @empty
                <tr><td class="kosong" colspan="7">Belum ada data.</td></tr>
            @endforelse
        </tbody>
    </table>
</body>
</html>
