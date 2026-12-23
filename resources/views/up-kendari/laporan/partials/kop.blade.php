@php
    /**
     * The 3-column kop of the front pages, like the other Laporan Project.
     *
     * @var string $title
     * @var string $periodLabel
     */
@endphp
<table class="k3-official-kop">
    <tr>
        <td rowspan="3" class="kop-logo-left">
            <img src="/logo/sidebar-logo.png" alt="PLN Nusantara Power" style="max-height: 42px; max-width: 120px;">
        </td>
        <td class="kop-center-cell">LAPORAN CBM, PDM &amp; MATURITY LEVEL UPDK KENDARI</td>
        <td rowspan="3" class="kop-logo-right pdm-kop-logo-right">
            <img src="/logo/mkp.jpg" alt="Mitra Karya Prima">
        </td>
    </tr>
    <tr><td class="kop-center-cell">{{ mb_strtoupper($periodLabel) }}</td></tr>
    <tr><td class="kop-center-cell kop-section-title">{{ $title }}</td></tr>
</table>
