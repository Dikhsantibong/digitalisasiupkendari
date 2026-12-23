@php
    use App\Support\UpKendariJadwal;

    $settings = $sheet['settings'];
    $colors = $definition['colors'];
    $weeks = UpKendariJadwal::weekKeys($settings['five_week_months']);
    $activities = collect($settings['activities'])->pluck('label', 'week');
    $groups = collect($sheet['rows'])->groupBy('group');
    $labelColumns = 1 + (int) $definition['travel_column'] + (int) $definition['status_column'];
    $columns = $labelColumns + count($weeks);

    // The semester report prints with wider margins, under the title of its section.
    $inReport ??= false;
    // The whole sheet stays on one A4 page: the rows share the height that is left.
    $bodyRows = count($sheet['rows']) * 2 + max(0, $groups->count() - 1);
    // dompdf adds the grid lines (1.5 pt) to every row, and 1 px to every column.
    $footerLines = max(3, $definition['has_items'] ? count($settings['items']) + 1 : 0);
    $available = ($inReport ? 484 : 555) - 52 - 24 - 6 - $footerLines * 9;
    $rowHeight = round(min(13, $available / max(1, $bodyRows)) - 1.5, 2);
    $fontSize = round(min(6.5, $rowHeight * 0.68), 2);
    // Shorter than the rows it spans: a taller picture would stretch them all.
    $bodyHeight = $rowHeight * $bodyRows;

    // The grid is 1069 px wide (A4 landscape within the margins); the weeks share what the labels leave.
    $unitWidth = $definition['status_column'] ? 132 : 144;
    $statusWidth = $definition['status_column'] ? 48 : 0;
    $travelWidth = $definition['travel_column'] ? 50 : 0;
    $weekWidth = round((($inReport ? 1026 : 1064) - $unitWidth - $statusWidth - $travelWidth) / count($weeks) - 1, 2);
    $fill = fn (?string $hex): string => $hex === null ? '' : "background-color:#{$hex};";

    // dompdf turns no text inside a table cell: a kegiatan is drawn as a picture.
    $vertical = function (string $label) use ($bodyHeight): string {
        $height = round($bodyHeight - 4, 2);
        $size = round(min(8, ($height - 8) / max(1, mb_strlen($label) * 0.68)), 2);
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="10" height="'.$height.'" viewBox="0 0 10 '.$height.'">'
            .'<text transform="translate('.round(5 + $size * 0.36, 2).' '.round($height / 2, 2).') rotate(-90)" text-anchor="middle" font-family="Helvetica" font-weight="bold" font-size="'.$size.'">'.e($label).'</text></svg>';

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    };
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>{{ $definition['title'] }} UP Kendari - {{ $sheet['year'] }}</title>
    <style>
        @page { size: A4 landscape; margin: 6mm 7mm; }
        * { box-sizing: border-box; }
        body { font-family: 'DejaVu Sans', Arial, sans-serif; font-size: 6.5pt; color: #000; margin: 0; }
        table { border-collapse: collapse; }
        .kop { width: 100%; border: 1.2px solid #000; }
        .kop td { border: 1px solid #000; vertical-align: middle; padding: 2px 4px; height: 50px; }
        .kop .logo { width: 104px; text-align: center; background: #fff; }
        .kop .logo img { max-width: 94px; max-height: 38px; }
        .kop .judul { text-align: center; font-weight: bold; font-size: 8pt; line-height: 1.15; }
        .kop .dokumen { width: 158px; padding: 0 6px; font-size: 6.5pt; background: #fff; }
        .dokumen table td { border: none; height: auto; padding: 1px 2px; font-size: 6.5pt; }
        .jadwal { width: 100%; border: 1.2px solid #000; border-top: none; }
        .jadwal th, .jadwal td { border: 1px solid #000; padding: 0; text-align: center; vertical-align: middle; line-height: 1; overflow: hidden; }
        .jadwal th { font-size: 5.2pt; height: 11px; }
        .jadwal td { font-size: {{ $fontSize }}pt; height: {{ $rowHeight }}pt; }
        .jadwal .unit { text-align: left; padding-left: 3px; font-weight: bold; white-space: nowrap; }
        .jadwal .status { font-weight: bold; }
        .kaki { width: 100%; margin-top: 4px; }
        .kaki td { vertical-align: top; padding: 0; font-size: 6pt; line-height: 1.2; }
        .warna { display: inline-block; width: 22px; height: 8px; border: 1px solid #000; }
    </style>
</head>
<body>
    <table class="kop">
        <tr>
            <td class="logo"><img src="{{ $logoLeft }}" alt="PLN Nusantara Power"></td>
            <td class="judul" style="{{ $fill($colors['header']) }}">
                @foreach ($definition['heading'] as $line)
                    <div>{{ $line }}</div>
                @endforeach
            </td>
            @if ($definition['document_box'])
                <td class="dokumen">
                    <table>
                        @foreach (['nomor' => 'Nomor Dokumen', 'tanggal_terbit' => 'Tanggal Terbit', 'revisi' => 'Revisi', 'halaman' => 'Halaman'] as $field => $label)
                            <tr>
                                <td style="white-space:nowrap;">{{ $label }}</td>
                                <td>:</td>
                                <td>{{ $settings['document'][$field] ?? '' }}</td>
                            </tr>
                        @endforeach
                    </table>
                </td>
            @else
                <td class="logo"><img src="{{ $logoRight }}" alt="Mitra Karya Prima"></td>
            @endif
        </tr>
    </table>

    <table class="jadwal">
        <thead>
            <tr>
                <th rowspan="2" style="width:{{ $unitWidth }}px;">UNIT &amp; SENTRAL</th>
                @if ($definition['travel_column'])
                    <th rowspan="2" style="width:{{ $travelWidth }}px; font-size:4.2pt;">LAMA<br>PERJALANAN</th>
                @endif
                @if ($definition['status_column'])
                    <th rowspan="2" style="width:{{ $statusWidth }}px;">RENCANA/<br>REALISASI</th>
                @endif
                @foreach (UpKendariJadwal::MONTHS as $index => $month)
                    <th colspan="{{ in_array($index + 1, $settings['five_week_months'], true) ? 5 : 4 }}">{{ $month }}</th>
                @endforeach
            </tr>
            <tr>
                @foreach ($weeks as $week)
                    <th style="width:{{ $weekWidth }}px; {{ in_array($week, $settings['red_weeks'], true) ? 'background-color:#FF0000;' : '' }}">M{{ explode('-', $week)[1] }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @foreach ($groups as $rows)
                @php $firstGroup = $loop->first; @endphp
                @unless ($firstGroup)
                    <tr>
                        <td colspan="{{ $labelColumns }}" style="{{ $fill($colors['separator']) }}">&nbsp;</td>
                        @foreach ($weeks as $week)
                            @unless ($activities->has($week))
                                <td style="{{ $fill($colors['separator']) }}"></td>
                            @endunless
                        @endforeach
                    </tr>
                @endunless
                @foreach ($rows as $row)
                    @php $firstRow = $firstGroup && $loop->first; @endphp
                    @foreach (['rencana', 'realisasi'] as $status)
                        <tr>
                            @if ($definition['status_column'])
                                @if ($status === 'rencana')
                                    <td rowspan="2" class="unit">{{ $row['no'] }}. {{ mb_strtoupper($row['name']) }}</td>
                                @endif
                                @if ($definition['travel_column'])
                                    <td class="status">{{ $status === 'rencana' ? $row['lama_perjalanan'] : '' }}</td>
                                @endif
                                <td class="status" style="{{ $fill($colors[$status.'_label']) }}">{{ strtoupper($status) }}</td>
                            @elseif ($status === 'rencana')
                                <td class="unit">{{ $row['no'] }}. {{ mb_strtoupper($row['name']) }}</td>
                            @else
                                <td class="status" style="{{ $fill($colors['realisasi_label']) }}">REALISASI</td>
                            @endif
                            @foreach ($weeks as $week)
                                @if ($activities->has($week))
                                    @if ($firstRow && $status === 'rencana')
                                        <td rowspan="{{ $bodyRows }}"><img src="{{ $vertical($activities[$week]) }}" style="width:10pt; height:{{ $bodyHeight - 4 }}pt;" alt="{{ $activities[$week] }}"></td>
                                    @endif
                                @else
                                    <td style="{{ in_array($week, $row[$status], true) ? $fill($colors[$status]) : '' }}"></td>
                                @endif
                            @endforeach
                        </tr>
                    @endforeach
                @endforeach
            @endforeach
        </tbody>
    </table>

    <table class="kaki">
        <tr>
            @if ($definition['has_items'] && $settings['items'] !== [])
                <td style="width:60%;">
                    <strong>Item CBM Rutin Quarterly :</strong>
                    @foreach ($settings['items'] as $item)
                        <div>{{ $loop->iteration }}. {{ $item }}</div>
                    @endforeach
                </td>
            @endif
            <td>
                <strong>Keterangan :</strong>
                <div><span class="warna" style="{{ $fill($colors['rencana']) }}"></span> RENCANA</div>
                <div><span class="warna" style="{{ $fill($colors['realisasi']) }}"></span> REALISASI</div>
            </td>
        </tr>
    </table>
</body>
</html>
