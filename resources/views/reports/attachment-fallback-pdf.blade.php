<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <style>
        @page {
            size: A4 portrait;
            margin: 18mm;
        }
        body {
            font-family: 'DejaVu Sans', sans-serif;
            color: #1e293b;
            font-size: 10pt;
            line-height: 1.5;
        }
        .box {
            border: 1.5px solid #cbd5e1;
            border-left: 5px solid #1e3a8a;
            border-radius: 4px;
            padding: 18px 20px;
            margin-top: 24px;
            background: #f8fafc;
        }
        .badge {
            font-size: 8.5pt;
            font-weight: bold;
            color: #1e3a8a;
            text-transform: uppercase;
            margin-bottom: 6px;
        }
        .title {
            font-size: 13pt;
            font-weight: bold;
            color: #0f172a;
            margin-bottom: 8px;
        }
        .meta {
            font-size: 9pt;
            color: #475569;
            margin-bottom: 12px;
        }
        .note {
            font-size: 9.5pt;
            color: #334155;
        }
    </style>
</head>
<body>
    <div class="box">
        <div class="badge">Lampiran {{ $index }} — Dokumen Pendukung</div>
        <div class="title">{{ $title }}</div>
        <div class="meta">
            {{ $scopeLabel !== '' ? $scopeLabel.' — ' : '' }}{{ $periodLabel }} &bull; File: {{ $originalName }}
        </div>
        <div class="note">
            Dokumen PDF ini menggunakan kompresi internal yang belum dapat digabung otomatis pada server ini.
            Silakan unduh file asli melalui tombol <strong>Lampiran</strong> pada halaman laporan untuk melihat isi dokumen secara lengkap.
        </div>
    </div>
</body>
</html>
