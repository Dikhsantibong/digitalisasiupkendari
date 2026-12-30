{{-- Laporan K3 & KAM and the PDF of its menus: the shared cover & page styles plus the lembar itself (user, 2026-12-27: every table line black). --}}
@include('k3.laporan.pengusahaan-styles', ['coverBleed' => '-11mm -10mm -15mm -10mm'])
<style>
    @page { margin: 11mm 10mm 15mm 10mm; }
    .k3p-kop, .k3p-table { width: 100%; border-collapse: collapse; color: #000; font-family: Arial, Helvetica, sans-serif; }
    .k3p-kop td, .k3p-table th, .k3p-table td { border: 1px solid #000; vertical-align: middle; }
    .k3p-symbol { font-family: 'DejaVu Sans', sans-serif; }

    .k3p-kop { margin-bottom: 8px; }
    .k3p-kop td { padding: 3px 6px; line-height: 1.25; }
    .k3p-kop-logo { width: 19%; text-align: center; }
    .k3p-kop-logo img { max-width: 116px; max-height: 44px; }
    .k3p-kop-emblem { width: 28%; text-align: center; }
    .k3p-kop-emblem img { height: 38px; width: auto; }
    .k3p-kop-org, .k3p-kop-center { text-align: center; font-weight: bold; font-size: 10px; }
    .k3p-kop-title { font-size: 12.5px; font-weight: bold; }
    .k3p-kop-period { font-size: 10px; font-weight: bold; margin-top: 2px; }
    .k3p-kop-label { width: 10%; font-size: 8.5px; font-weight: bold; white-space: nowrap; }
    .k3p-kop-value { width: 18%; font-size: 8.5px; }
    .k3p-kop-aside { text-align: center; font-size: 8.5px; }

    .k3p-table th, .k3p-table td { padding: 4px 5px; font-size: 10px; line-height: 1.25; }
    .k3p-table th { background-color: #163a5f; color: #ffffff; font-weight: bold; text-align: center; }
    .k3p-table tr { page-break-inside: avoid; }
    .k3p-wide th, .k3p-wide td { padding: 3px 4px; font-size: 9px; }
    .k3p-days th, .k3p-days td { font-size: 8px; }
    .k3p-days th, .k3p-days td.k3p-c { padding: 3px 1px; }
    .k3p-meta, .k3p-source { margin-bottom: 8px; }
    .k3p-source td { color: #b91c1c; font-size: 9px; font-style: italic; }
    .k3p-meta td { width: 34%; }
    .k3p-meta td.k3p-label { width: 16%; }
    .k3p-note, .k3p-photos { margin-top: 8px; }
    .k3p-note td.k3p-label { width: 12%; }
    .k3p-table td.k3p-label { font-weight: bold; background-color: #eef4fa; color: #0b2545; }
    .k3p-toc th, .k3p-toc td { padding: 5.5px 7px; font-size: 11px; }
    .k3p-toc a { color: #000; text-decoration: none; }
    .k3p-photos td { width: 33.33%; }
    .k3p-photos img { max-width: 260px; max-height: 190px; }

    .k3p-table .k3p-c { text-align: center; }
    .k3p-table .k3p-r { text-align: right; }
    .k3p-table .k3p-b { font-weight: bold; }
    .k3p-table .k3p-i { font-style: italic; }
    .k3p-table .k3p-group { background-color: #dbe7f3; color: #0b2545; }
    .k3p-table .k3p-i.k3p-group { background-color: #eef4fa; }
    .k3p-table td.k3p-red { background-color: #fbe0e0; }
    .k3p-table th.k3p-red { background-color: #991b1b; color: #ffffff; }
    /* Rencana light blue, realisasi light green, black tick on both (user, 2026-12-28: no dark cells). */
    .k3p-table td.k3p-rencana { background-color: #bfdbfe; }
    .k3p-table td.k3p-realisasi { background-color: #86efac; }
    .k3p-table td.k3p-progres { background-color: #fde68a; }
    .k3p-table .k3p-bad { color: #b91c1c; }

    /* A form not filled in yet (k3/laporan/partials/no-data). */
    .k3-no-data { margin: 10px 0 16px 0; }
    .k3-red-line { height: 3px; margin: 0 0 4px 0; background-color: #dc2626; }
    .k3-no-data-text { color: #b91c1c; font-size: 10px; font-style: italic; }
</style>
