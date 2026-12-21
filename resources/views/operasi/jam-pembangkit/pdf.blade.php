{{-- Jam Pembangkit: the PDF page of every jenis jam (operasi.jam-mesin.pdf), one after another. --}}
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Jam Pembangkit</title>
    <style>
        @page { size: A4 portrait; margin: 10mm 10mm; }
        body { margin: 0; }
        .page-break { page-break-after: always; }
{!! $styles !!}
    </style>
</head>
<body>
@foreach ($pages as $page)
    <div class="jam-page" data-sheet="{{ $page['name'] }}">{!! $page['body'] !!}</div>
    @if (! $loop->last)
        <div class="page-break"></div>
    @endif
@endforeach
</body>
</html>
