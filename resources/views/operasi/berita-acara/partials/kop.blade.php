{{-- Header of the Berita Acara kWh feeder, BBM and pelumas: the ribbon kop, the
     organisation and the document box. Params: $document, $unitName, $halaman. --}}
@include('operasi.partials.kop-pita', ['unitName' => $unitName, 'kiri' => 15, 'embed' => false])
<table style="width:100%; border-collapse:collapse;">
    <tr>
        <td style="vertical-align:middle;">
            <div class="ba-org">
                UNIT INDUK PEMBANGKITAN DAN PENYALURAN SULAWESI<br>
                UNIT PELAKSANA PENGENDALIAN PEMBANGKITAN KENDARI<br>
                <small>SISTEM MANAJEMEN TERINTEGRASI (9001-14001-45001-SMK3-SMP)</small>
            </div>
        </td>
        <td style="width:38%; vertical-align:top;">
            <table class="ba-meta">
                <tr><td>No. Dokumen</td><td>SMT-FM-EPI-01.04</td></tr>
                <tr><td>Revisi</td><td>{{ $document['revision'] ?? '00' }}</td></tr>
                <tr><td>Tanggal</td><td>{{ $document['revision_date'] ?? '' }}</td></tr>
                <tr><td>Halaman</td><td>{{ $halaman ?? '1 dari 1' }}</td></tr>
            </table>
        </td>
    </tr>
</table>
<hr class="ba-hr">
