{{-- Batch PDF (A4 landscape) Logsheet Operator — gabungan multi mesin / periode. Data: LogsheetExportBuilder::renderPdf(). --}}
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Gabungan Logsheet Operator</title>
    <style>
        @page { size: A4 landscape; margin: 8mm 8mm 13mm 8mm; }
        body { font-family: 'DejaVu Sans', Arial, sans-serif; font-size: 7px; color: #000; margin: 0; }
        table { border-collapse: collapse; width: 100%; }
        .head td { vertical-align: middle; }
        .head img { max-height: 30px; max-width: 120px; }
        .title { text-align: center; font-weight: bold; font-size: 12px; }
        .sub { text-align: center; font-size: 8px; padding-top: 2px; }
        .info td { font-size: 8px; padding: 1px 4px; }
        .grid th, .grid td { border: 1px solid #000; padding: 1.5px 2px; text-align: center; }
        .grid th { background: #d9d9d9; font-weight: bold; font-size: 6.5px; }
        .grid th.uom { background: #f2f2f2; font-weight: normal; font-size: 6px; }
        .grid td.jam { font-weight: bold; background: #f2f2f2; }
        .grid tr.ref td { background: #f7f7f7; font-size: 6.5px; }
        .grid tr.peak td { background: #fff7e0; }
        .stats td { border: 1px solid #000; padding: 2px 4px; font-size: 7.5px; }
        .sig-block { width: 100%; border-collapse: collapse; margin-top: 6px; page-break-inside: avoid; }
        .sig-block td { width: 33.33%; text-align: center; vertical-align: top; padding: 0 6px; border: none; }
        .sig-caption { font-weight: bold; font-size: 7px; text-transform: uppercase; }
        .sig-position { font-weight: bold; font-size: 7px; margin-top: 1px; }
        .sig-name { font-weight: bold; font-size: 7px; text-decoration: underline; }
        .page-break { page-break-after: always; }
    </style>
</head>
<body>
    @foreach($entries as $entry)
        <div class="{{ !$loop->last ? 'page-break' : '' }}">
            @include('operator.partials.logsheet-page', $entry + ['logoLeft' => $logoLeft, 'logoRight' => $logoRight])
        </div>
    @endforeach
</body>
</html>
