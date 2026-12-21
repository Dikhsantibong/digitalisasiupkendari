{{--
    Shared <head> of the Laporan Operasi data pages (LaporanPembangkitPages,
    user 2026-12-22): A4 landscape, DejaVu Sans, Excel-like grid.
    Params: $title, $fontSize (optional, px).
--}}
<meta charset="utf-8">
<title>{{ $title }}</title>
<style>
    @page { size: A4 landscape; margin: 8mm 8mm; }
    body { font-family: 'DejaVu Sans', Arial, Helvetica, sans-serif; font-size: {{ $fontSize ?? 7 }}px; color: #0f172a; margin: 0; }
    .title { text-align: center; font-weight: bold; font-size: 11px; margin: 2px 0 0; }
    .period { text-align: center; font-weight: bold; font-size: 9px; margin: 1px 0 6px; }
    table.grid { border-collapse: collapse; width: 100%; }
    table.grid th, table.grid td { border: 0.6px solid #475569; padding: 2px 3px; vertical-align: middle; }
    table.grid th { background: #dbe5f1; font-weight: bold; text-align: center; }
    table.grid td.n { text-align: right; white-space: nowrap; }
    table.grid td.c { text-align: center; }
    table.grid tr.total td { background: #fff2cc; font-weight: bold; }
    table.grid tr.sub td { background: #f8fafc; font-weight: bold; }
    .ns { font-size: 0.9em; color: #475569; }
    .note { font-size: 6.5px; color: #475569; margin-top: 4px; }
    .open { background: #fecaca; font-weight: bold; text-align: center; }
    .close { background: #bbf7d0; font-weight: bold; text-align: center; }
</style>
