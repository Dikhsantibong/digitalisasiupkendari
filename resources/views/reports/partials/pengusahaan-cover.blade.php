{{--
    Sampul laporan divisi (Operasi, Pemeliharaan, K3) — shared by HAR, K3, Operasi & Laporan UL.
    Params: $title (e.g. "LAPORAN KINERJA K3 & KAM"), $unitName, $monthName, $year,
    optional $id (anchor of the cover), $subtitle (line under the title) and
    $rightLogo / $rightLogoAlt (default the K3 logo; false = no second logo).
    User (2026-12-28): a corporate cover in the PLN colours, no photo. The artwork is
    public/images/laporan/sampul.svg (inlined for dompdf by EmbedsReportLogo). A document saved
    with the former cover gets this one from EmbedsReportLogo::withCurrentCover(): change both together.
--}}
<div class="pc-cover" @isset($id) id="{{ $id }}" @endisset>
    <div class="pc-photo-frame">
        <img src="/images/laporan/sampul.svg" alt="" class="pc-photo">
    </div>

    <table class="pc-header">
        <tr>
            <td class="pc-logo-left"><img src="/logo/sidebar-logo.png" alt="Logo PLN"></td>
            @if (($rightLogo ?? null) !== false)
                <td class="pc-logo-right"><img src="{{ $rightLogo ?? '/logo/k3.png' }}" alt="{{ $rightLogoAlt ?? 'Logo K3' }}"></td>
            @endif
        </tr>
    </table>

    <div class="pc-title-box">
        <h1 class="pc-title">{{ $title }}</h1>
        @isset($subtitle)
            <div class="pc-subtitle">{{ $subtitle }}</div>
        @endisset
    </div>

    <div class="pc-period-box">
        <div class="pc-period">PERIODE {{ strtoupper((string) ($monthName ?? '')) }} {{ $year ?? '' }}</div>
    </div>

    <div class="pc-org">
        <div class="pc-company">PT. PLN NUSANTARA POWER</div>
        <div class="pc-parent">UNIT PELAKSANA PENGENDALIAN PEMBANGKITAN KENDARI</div>
        <div class="pc-unit">UNIT LAYANAN PUSAT LISTRIK TENAGA DIESEL {{ strtoupper(preg_replace('/^PLTD\s+/i', '', (string) ($unitName ?? ''))) }}</div>
    </div>
</div>
