{{-- Sampul Laporan UL: the cover of the Laporan Operasi, Pemeliharaan & K3 (user, 2026-12-28).
     PLN Nusantara Power only, no MKP logo (user, 2026-11-18). $cover: UlReportDocumentBuilder::cover(). --}}
<div class="ul-section" id="sec-1">
    @include('reports.partials.pengusahaan-cover', [
        'title' => $cover['title'],
        'subtitle' => $cover['units'],
        'unitName' => $cover['ul'],
        'monthName' => $cover['period'],
        'rightLogo' => false,
    ])
</div>
