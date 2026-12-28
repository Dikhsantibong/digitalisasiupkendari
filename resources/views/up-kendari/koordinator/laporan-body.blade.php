{{--
    Laporan Koordinator Project of UP Kendari (user, 2026-12-29): only its
    Sampul for now. What it reports is added below as further `.pdm-section`
    blocks (`.pdm-landscape` for a landscape page).

    @var string $period  e.g. "Desember 2026"
--}}

{{-- ===================== SAMPUL (portrait) ===================== --}}
<div class="pdm-section" id="sec-1">
    <div class="k3-cover">
        <svg class="k3-cover-bg" viewBox="0 0 794 1123" xmlns="http://www.w3.org/2000/svg">
            <polygon points="0,0 210,0 0,270" fill="#0b2545" />
            <polygon points="210,0 248,0 0,320 0,270" fill="#00a3e0" />
            <polygon points="248,0 262,0 0,338 0,320" fill="#f59e0b" />
            <polygon points="0,110 135,35 110,170 0,230" fill="#0080b0" opacity="0.25" />
            <polygon points="460,1123 794,520 794,1123" fill="#005b82" />
            <path d="M 0 715 Q 220 815 540 735 Q 568 725 565 750 C 560 780 480 960 470 1123 L 0 1123 Z" fill="#0b2545" />
            <path d="M 0 707 Q 220 807 540 727 Q 575 717 572 750 C 567 780 487 960 477 1123 L 470 1123 C 480 960 560 780 565 750 Q 568 725 540 735 Q 220 815 0 715 Z" fill="#f59e0b" />
        </svg>

        <div class="k3-cover-content">
            <div class="k3-cover-logos">
                <table class="k3-logos-table">
                    <tr>
                        <td class="k3-logo-cell-left"><img src="/logo/sidebar-logo.png" class="k3-logo-pln" alt="PLN Nusantara Power"></td>
                        <td class="k3-logo-divider-cell"><div class="k3-logo-vdiv"></div></td>
                        <td class="k3-logo-cell-right"><img src="/logo/mkp.jpg" class="k3-logo-mkp" alt="Mitra Karya Prima"></td>
                    </tr>
                </table>
            </div>

            <div class="k3-cover-title-wrap">
                <h1 class="k3-cover-main-title">LAPORAN<br>KOORDINATOR PROJECT<br>UP KENDARI</h1>
                <div class="k3-cover-title-line"></div>
            </div>

            <div class="k3-cover-spec-box">
                <table class="k3-spec-table">
                    <tr>
                        <td class="k3-spec-label">NAMA UNIT</td>
                        <td class="k3-spec-colon">:</td>
                        <td class="k3-spec-val">UP KENDARI</td>
                    </tr>
                    <tr>
                        <td class="k3-spec-label">PERIODE PELAPORAN</td>
                        <td class="k3-spec-colon">:</td>
                        <td class="k3-spec-val">{{ mb_strtoupper($period) }}</td>
                    </tr>
                </table>
            </div>
        </div>

        <div class="k3-cover-pillars-badge">
            <table class="k3-pillars-table">
                <tr>
                    <td class="k3-pillar-item"><span class="k3-p-text"><strong>ANDAL</strong><small>RELIABLE</small></span></td>
                    <td class="k3-pillar-sep">|</td>
                    <td class="k3-pillar-item"><span class="k3-p-text"><strong>EFISIEN</strong><small>EFFICIENT</small></span></td>
                    <td class="k3-pillar-sep">|</td>
                    <td class="k3-pillar-item"><span class="k3-p-text"><strong>BERSIH</strong><small>CLEAN</small></span></td>
                    <td class="k3-pillar-sep">|</td>
                    <td class="k3-pillar-item"><span class="k3-p-text"><strong>AMAN</strong><small>SAFE</small></span></td>
                </tr>
            </table>
        </div>
    </div>
</div>
