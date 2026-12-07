<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <style>
        @page {
            size: A4 portrait;
            margin: 12mm;
        }
        body {
            font-family: 'DejaVu Sans', sans-serif;
            margin: 0;
            padding: 0;
            color: #111827;
            font-size: 9.5pt;
        }
        .header {
            border-bottom: 1.5px solid #1e3a8a;
            padding-bottom: 6px;
            margin-bottom: 10px;
        }
        .badge {
            display: inline-block;
            background: #e0e7ff;
            color: #1e3a8a;
            font-size: 7.5pt;
            font-weight: bold;
            padding: 2px 7px;
            border-radius: 3px;
            text-transform: uppercase;
            letter-spacing: 0.4px;
            margin-bottom: 4px;
        }
        .title {
            font-size: 12pt;
            font-weight: bold;
            margin: 2px 0;
            color: #0f172a;
        }
        .meta {
            font-size: 8.5pt;
            color: #475569;
        }
        .image-box {
            text-align: center;
            margin-top: 8px;
        }
        .image-box img {
            max-width: 100%;
            max-height: 235mm;
            height: auto;
            width: auto;
            border: 1px solid #cbd5e1;
            padding: 3px;
            background: #ffffff;
        }
    </style>
</head>
<body>
    <div class="header">
        <div class="badge">Lampiran {{ $index }}</div>
        <div class="title">{{ $title }}</div>
        <div class="meta">
            {{ $scopeLabel !== '' ? $scopeLabel.' — ' : '' }}{{ $periodLabel }} &bull; File: {{ $originalName }}
        </div>
    </div>
    <div class="image-box">
        <img src="{{ $dataUri }}" alt="{{ $title }}">
    </div>
</body>
</html>
