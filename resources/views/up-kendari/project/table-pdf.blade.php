<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>{{ end($heading) }}</title>
    <style>
        @page { size: A4 landscape; margin: 10mm; }
        * { box-sizing: border-box; }
        body { font-family: 'DejaVu Sans', Arial, sans-serif; font-size: 8pt; color: #000; margin: 0; }
        table { border-collapse: collapse; width: 100%; }
        .kop td { vertical-align: middle; padding: 0 2px 8px; }
        .kop .logo { width: 150px; }
        .kop .judul { text-align: center; font-weight: bold; font-size: 10pt; line-height: 1.5; }
        .data th, .data td { border: 1px solid #000; padding: 4px 5px; vertical-align: middle; }
        .data th { background-color: #D9E1F2; text-align: center; font-size: 7.5pt; }
        .data tr { page-break-inside: avoid; }
        .data .no { width: 30px; text-align: center; }
        .data .tengah { text-align: center; }
        .kosong { text-align: center; padding: 12px; }
    </style>
</head>
<body>
    @include('up-kendari.project.kop')
    <table class="data">
        <thead>
            <tr>
                <th class="no">NO</th>
                @foreach ($columns as $column)
                    <th @if ($column['width']) style="width:{{ $column['width'] }}%;" @endif>{{ $column['label'] }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $row)
                <tr>
                    <td class="no">{{ $loop->iteration }}</td>
                    @foreach ($columns as $column)
                        <td @class(['tengah' => $column['center']])>{!! nl2br(e($row[$column['key']])) !!}</td>
                    @endforeach
                </tr>
            @empty
                <tr><td class="kosong" colspan="{{ count($columns) + 1 }}">Belum ada data.</td></tr>
            @endforelse
        </tbody>
    </table>
</body>
</html>
