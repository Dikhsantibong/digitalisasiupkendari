@php
    /**
     * Official kop (PLN logo · organisation lines) of the Laporan UL pages —
     * without the MKP logo (user, 2026-11-18). The logo size is in styles.blade.php.
     *
     * @var string $title
     * @var string $ulName
     */
@endphp
<table class="k3-official-kop">
    <tr>
        <td rowspan="4" class="kop-logo-left">
            <img src="/logo/sidebar-logo.png" alt="PLN Nusantara Power">
        </td>
        <td class="kop-center-cell">{{ \App\Services\Reports\UlReportDocumentBuilder::KOP }}</td>
    </tr>
    <tr><td class="kop-center-cell">{{ mb_strtoupper($ulName) }}</td></tr>
    <tr><td class="kop-center-cell">LAPORAN UNIT LAYANAN</td></tr>
    <tr><td class="kop-center-cell kop-section-title">{{ $title }}</td></tr>
</table>
