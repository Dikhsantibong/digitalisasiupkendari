<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    @include('k3.laporan.pengusahaan-styles')
    <style>
        @page { margin: 10mm 10mm 14mm; }
        body { font-family: 'DejaVu Sans', Arial, sans-serif; }
    </style>
</head>
<body>
{!! $content !!}
</body>
</html>
