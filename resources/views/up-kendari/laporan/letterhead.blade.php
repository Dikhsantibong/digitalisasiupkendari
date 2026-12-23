{{-- Letterhead of the Laporan CBM, PDM & Maturity Level above the editor: logos + kop. --}}
<table style="width:100%; border-collapse:collapse;">
    <tr>
        <td style="width:130px; vertical-align:middle;"><img src="/logo/sidebar-logo.png" alt="PLN Nusantara Power" style="height:46px;"></td>
        <td style="vertical-align:middle;">
            <div class="har-org">
                PLN NUSANTARA POWER<br>
                {{ mb_strtoupper($data['report']['unit']['name']) }}<br>
                <small>{{ $data['document']['title'] }} — {{ mb_strtoupper($data['report']['period']['label']) }}</small>
            </div>
        </td>
        <td style="width:130px; text-align:right; vertical-align:middle;"><img src="/logo/mkp.jpg" alt="Mitra Karya Prima" style="height:46px;"></td>
    </tr>
</table>
<hr class="har-hr">
