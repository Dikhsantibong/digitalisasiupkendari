@php
    use App\Support\UpKendariFormulir;

    $columns = $definition['columns'];
    $grouped = collect($definition['rows'])->contains(fn (array $row): bool => $row['group'] !== null);
    $labelColumns = $grouped ? 2 : 1;
    $columnWidth = round(76 / count($columns), 3);
    $few = count($columns) <= 5;
    // Everything above Dokumentasi Ukur stays on the first page; many rows share the height.
    // The semester report leaves less of it: wider margins and the title of the section.
    $rowHeight = min(27, round((($inReport ?? false) ? 200 : 235) / count($definition['rows']), 1));

    $identity = [
        ['Unit/ Pembangkit', $record->site->name],
        ['Engine/Equipment', $record->engine],
        ...collect(['nomor_seri', 'titik_ambil_data'])->intersect($definition['identity'])->map(fn (string $field): array => [UpKendariFormulir::IDENTITY_LABELS[$field], $record->{$field}])->all(),
        ['Hari & Tanggal Pelaksanaan', $dateLabel],
        ...collect(['merk_tipe_oli'])->intersect($definition['identity'])->map(fn (string $field): array => [UpKendariFormulir::IDENTITY_LABELS[$field], $record->{$field}])->all(),
    ];

    // dompdf turns no text inside a table cell: the upright group title is drawn as a picture.
    $vertical = function (string $label, int $rows) use ($rowHeight): string {
        $height = round($rowHeight * $rows - 4, 2);
        $size = round(min(7, $height / max(1, mb_strlen($label) * 0.7)), 2);
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="12" height="'.$height.'" viewBox="0 0 12 '.$height.'">'
            .'<text transform="translate('.round(6 + $size * 0.36, 2).' '.round($height / 2, 2).') rotate(-90)" text-anchor="middle" font-family="Helvetica" font-size="'.$size.'">'.e($label).'</text></svg>';

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    };
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>{{ $definition['title'] }} - {{ $record->site->name }} - {{ $dateLabel }}</title>
    <style>
        @page { size: A4 landscape; margin: 8mm 9mm; }
        * { box-sizing: border-box; }
        body { font-family: 'DejaVu Sans', Arial, sans-serif; font-size: 7.5pt; color: #000; margin: 0; }
        table { border-collapse: collapse; width: 100%; }
        .kop td { vertical-align: middle; padding: 0 2px 4px; }
        .kop .logo { width: 150px; }
        .kop .judul { text-align: center; font-weight: bold; font-size: 10pt; line-height: 1.5; }
        .identitas { margin-bottom: 6px; }
        .identitas td { padding: 1.5px 2px; vertical-align: top; }
        .identitas .nama { width: 170px; }
        .identitas .titik { width: 10px; }
        .identitas .isi { font-weight: bold; }
        .ukur th, .ukur td { border: 1px solid #000; padding: 2px 4px; vertical-align: middle; }
        .ukur th { background-color: #D9E1F2; text-align: center; font-size: {{ $few ? '7.5pt' : '6.5pt' }}; }
        .ukur td { height: {{ $rowHeight }}pt; }
        .ukur .no { width: 28px; text-align: center; }
        .ukur .nilai { text-align: center; }
        .ukur .grup { width: 26px; text-align: center; padding: 0; }
        .ukur .teks { font-weight: bold; }
        .dokumentasi { margin-top: 8px; }
        .foto { display: inline-block; width: 32%; margin: 6px 0.5% 0; text-align: center; page-break-inside: avoid; }
        .foto img { max-width: 100%; max-height: 210px; border: 1px solid #000; }
    </style>
</head>
<body>
    <table class="kop">
        <tr>
            <td class="logo"><img src="{{ $logoLeft }}" alt="PLN Nusantara Power" style="height:32px;"></td>
            <td class="judul">
                @foreach (UpKendariFormulir::HEADING as $line)
                    <div>{{ $line }}</div>
                @endforeach
            </td>
            <td class="logo" style="text-align:right;"><img src="{{ $logoRight }}" alt="Mitra Karya Prima" style="height:36px;"></td>
        </tr>
    </table>

    <table class="identitas">
        @foreach ($identity as [$label, $value])
            <tr>
                <td class="nama">{{ $label }}</td>
                <td class="titik">:</td>
                <td class="isi">{{ $value }}</td>
            </tr>
        @endforeach
    </table>

    <table class="ukur">
        <thead>
            <tr>
                <th class="no" @if ($definition['column_group']) rowspan="2" @endif>NO</th>
                <th colspan="{{ $labelColumns }}" @if ($definition['column_group']) rowspan="2" @endif>URAIAN DATA</th>
                @if ($definition['column_group'])
                    <th colspan="{{ count($columns) }}">{{ $definition['column_group'] }}</th>
                    </tr><tr>
                @endif
                @foreach ($columns as $column)
                    <th style="width:{{ $columnWidth }}%;">{{ $column['label'] }}@if ($column['unit'])<br>({{ $column['unit'] }})@endif</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @foreach ($definition['rows'] as $index => $row)
                @php
                    $sameNumber = collect($definition['rows'])->where('no', $row['no'])->count();
                    $first = $index === 0 || $definition['rows'][$index - 1]['no'] !== $row['no'];
                @endphp
                <tr>
                    @if ($first)
                        <td class="no" rowspan="{{ $sameNumber }}">{{ $row['no'] }}</td>
                    @endif
                    @if ($row['group'] !== null && $first)
                        <td class="grup" rowspan="{{ $sameNumber }}"><img src="{{ $vertical($row['group'], $sameNumber) }}" alt="{{ $row['group'] }}"></td>
                    @endif
                    <td @if ($row['group'] === null) colspan="{{ $labelColumns }}" @endif>{{ $row['label'] }}</td>
                    @foreach ($columns as $column)
                        <td class="nilai">{{ $values[$row['key']][$column['key']] }}</td>
                    @endforeach
                </tr>
            @endforeach
            @foreach (UpKendariFormulir::TEXTS as $field => $label)
                <tr>
                    <td class="no">{{ $definition['text_no'] + $loop->index }}</td>
                    <td colspan="{{ $labelColumns }}">{{ $label }}</td>
                    <td class="teks" colspan="{{ count($columns) }}">{!! nl2br(e($record->{$field})) !!}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <div class="dokumentasi">Dokumentasi Ukur :</div>
    @foreach ($photos as $photo)
        <div class="foto"><img src="{{ $photo }}" alt="Dokumentasi ukur {{ $loop->iteration }}"></div>
    @endforeach
</body>
</html>
