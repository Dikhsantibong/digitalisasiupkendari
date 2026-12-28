{{-- BA Pengiriman/Transaksi Energi Listrik (user, 2026-12-22): kop and signatures in the style of the other
     Operasi Berita Acara; table as the unit's form SMT-FM-KIT-01.09. --}}
@php
    $stand = fn ($v) => $v === null || $v === '' ? '' : number_format((float) $v, 3, ',', '.');
    $kali = fn ($v) => $v === null || $v === '' ? '' : number_format((float) $v, 2, ',', '.');
    $hasil = fn ($v) => $v === null || $v === '' || (float) $v == 0.0 ? '-' : number_format((float) $v, 1, ',', '.');
    $meters = ['kwh_out' => 'kWh Out (Export)', 'kvarh_out' => 'kVarh Out (Export)', 'kwh_in' => 'kWh In (Import)', 'kvarh_in' => 'kVarh In (Import)'];
    $rows = $data['energi_rows'] ?? [];
    $totals = $data['energi_totals'] ?? [];
    $pihak = $data['pihak'] ?? [];
    $periode = $data['periode'] ?? [];
    $pembangkit = (string) ($pihak['pembangkit'] ?? mb_strtoupper($data['unit']['name'] ?? ''));
    $jenisPembangkit = strtok($pembangkit, ' ') ?: $pembangkit;

    $signers = $data['signers'] ?? [];
    $manajerPos = (string) ($signers['manajer_title'] ?? 'Manager UL');
    $tlPos = (string) ($signers['tl_title'] ?? 'Team Leader Operasi');
    $manajerMark = $signers['manajer_mark'] ?? [
        'mode' => ! empty($signers['manajer_signature']) ? 'image' : null,
        'image' => $signers['manajer_signature'] ?? null,
        'position' => $manajerPos,
    ];
    $tlMark = $signers['tl_mark'] ?? [
        'mode' => ! empty($signers['tl_signature']) ? 'image' : null,
        'image' => $signers['tl_signature'] ?? null,
        'position' => $tlPos,
    ];
@endphp
@include('operasi.partials.kop-pita', ['unitName' => $data['unit']['name'] ?? '', 'kiri' => 15, 'embed' => false])
<table style="width:100%; border-collapse:collapse;">
    <tr>
        <td style="width:70px;"></td>
        <td style="vertical-align:middle;">
            <div class="ba-org">
                PT PLN NUSANTARA POWER<br>
                UNIT PELAKSANA PENGENDALIAN PEMBANGKITAN KENDARI<br>
                SISTEM MANAJEMEN TERINTEGRASI<br>
                <small>(9001 - 14001 - 45001 - SMK3 - SMP)</small>
            </div>
        </td>
        <td style="width:70px; vertical-align:middle; text-align:right;">
            <img src="/logo/k3.png" alt="K3" style="height:52px;">
        </td>
    </tr>
</table>
<table style="width:100%; border-collapse:collapse; margin-top:6px;">
    <tr>
        <td style="border:1px solid #000; text-align:center; font-weight:bold; font-size:12px; vertical-align:middle; padding:6px;">
            {{ $data['document']['title'] }}
        </td>
        <td style="width:38%; vertical-align:top; padding:0;">
            <table class="ba-meta" style="margin-top:0;">
                <tr><td style="width:42%;">No. Dokumen</td><td>SMT-FM-KIT-01.09</td></tr>
                <tr><td>Revisi</td><td>{{ $data['document']['revision'] ?? '' }}</td></tr>
                <tr><td>Tanggal</td><td>{{ ! empty($data['document']['revision_date']) ? \App\Support\Indonesian::longDate(\Illuminate\Support\Carbon::parse($data['document']['revision_date'])) : '' }}</td></tr>
                <tr><td>Halaman</td><td>1 dari 1</td></tr>
            </table>
        </td>
    </tr>
</table>

<div style="text-align:center; font-weight:bold; margin-top:10px; line-height:1.35;">
    <div style="font-size:12px;">{{ $pembangkit }}</div>
    <div style="font-size:12px;">{{ $periode['bulan'] ?? '' }}</div>
    <div style="font-size:12px;">PERIODE PENCATATAN {{ $periode['pencatatan'] ?? '' }}</div>
</div>

<p style="margin:10px 0 4px; font-weight:bold;">A. KWH MESIN PEMBANGKIT PENCATATAN PKL {{ $periode['jam'] ?? '10:00' }} WITA</p>

<table class="ba-feeder ba-energi">
    <thead>
        <tr>
            <th rowspan="2" style="width:24px;">NO</th>
            <th colspan="3">PENGGERAK</th>
            <th rowspan="2" style="width:84px;">STAND AWAL</th>
            <th rowspan="2" style="width:84px;">STAND AKHIR</th>
            <th rowspan="2" style="width:56px;">FAKTOR KALI</th>
            <th rowspan="2" style="width:84px;">METER TRANSAKSI<br>(KWH)</th>
        </tr>
        <tr>
            <th>MERK</th>
            <th style="width:34px;">UNIT</th>
            <th style="width:92px;">JENIS</th>
        </tr>
    </thead>
    <tbody>
        <tr><td colspan="8" class="l" style="font-weight:bold;">{{ $jenisPembangkit }}</td></tr>
        @forelse ($rows as $idx => $row)
            @foreach ($meters as $meter => $label)
                @php($reading = $row[$meter] ?? [])
                <tr>
                    @if ($loop->first)
                        <td rowspan="4" class="c" style="vertical-align:middle;">{{ $idx + 1 }}</td>
                        <td rowspan="4" class="c" style="vertical-align:middle; font-weight:bold;">{{ $row['merk'] ?? '' }}</td>
                        <td rowspan="4" class="c" style="vertical-align:middle;">{{ $row['unit'] ?? '' }}</td>
                    @endif
                    <td class="l" style="font-size:9px;">{{ $label }}</td>
                    <td class="r">{{ $stand($reading['awal'] ?? null) }}</td>
                    <td class="r">{{ $stand($reading['akhir'] ?? null) }}</td>
                    <td class="c">{{ $kali($reading['f_kali'] ?? null) }}</td>
                    <td class="r">{{ $hasil($reading['hasil'] ?? null) }}</td>
                </tr>
            @endforeach
        @empty
            <tr><td colspan="8" class="c" style="padding:10px;">Belum ada mesin aktif untuk unit ini.</td></tr>
        @endforelse
        <tr>
            <td class="c">{{ count($rows) + 1 }}</td>
            <td class="c" style="font-weight:bold;">PS</td>
            <td></td>
            <td class="l" style="font-size:9px;">kWh</td>
            <td></td>
            <td></td>
            <td></td>
            <td class="r">{{ $hasil($data['energi_ps'] ?? null) }}</td>
        </tr>
        @foreach ([
            ['Jumlah kWh Out (Export)', 'kwh_out'],
            ['Jumlah kVarh Out (Export)', 'kvarh_out'],
            ['Jumlah kWh In (Import)', 'kwh_in'],
            ['Jumlah kVarh In (Import)', 'kvarh_in'],
            ['Jumlah kWh PS', 'kwh_ps'],
        ] as [$label, $key])
            <tr>
                <td colspan="7" class="l" style="font-weight:bold; font-style:italic;">{{ $label }}</td>
                <td class="r">{{ $hasil($totals[$key] ?? null) }}</td>
            </tr>
        @endforeach
        <tr class="total">
            <td colspan="7" class="l">Total kWh (NETT)</td>
            <td class="r">{{ $hasil($totals['nett'] ?? null) }}</td>
        </tr>
    </tbody>
</table>

<p class="ba-note" style="margin-bottom:2px;"><strong>CATATAN :</strong></p>
<p style="margin:0; font-style:italic; font-weight:bold;">{{ ! empty($data['catatan']) ? $data['catatan'] : '..................................................' }}</p>

<p class="ba-note">Berita acara ini telah mendapat persetujuan dan ditanda tangani oleh :</p>

<table class="ba-sign" style="width:100%; margin-top:6px; border-collapse:collapse;">
    <tr><td></td><td style="text-align:center;">{{ $data['print_place_date'] ?? '' }}</td></tr>
    <tr>
        <td style="width:50%; text-align:center; vertical-align:top; padding-top:6px;">
            <div style="font-weight:bold;">PT PLN NUSANTARA POWER</div>
            <div style="font-weight:bold;">{{ $pembangkit }}</div>
            @include('reports.partials.signature-mark', ['signer' => $tlMark, 'height' => 58, 'qrSize' => 48])
            <div style="font-weight:bold; text-decoration:underline;">{{ $signers['tl_operasi'] ?? '(………………………)' }}</div>
            <div style="font-weight:bold;">{{ mb_strtoupper($tlPos) }}</div>
        </td>
        <td style="width:50%;"></td>
    </tr>
    <tr>
        <td style="width:50%; text-align:center; vertical-align:top; padding-top:18px;">
            <div style="font-weight:bold;">PT PLN NUSANTARA POWER</div>
            <div style="font-weight:bold;">{{ $pihak['ul'] ?? '' }}</div>
            @include('reports.partials.signature-mark', ['signer' => $manajerMark, 'height' => 58, 'qrSize' => 48])
            <div style="font-weight:bold; text-decoration:underline;">{{ $signers['manajer'] ?? '(………………………)' }}</div>
            <div style="font-weight:bold;">{{ mb_strtoupper($manajerPos) }}</div>
        </td>
        <td style="width:50%; text-align:center; vertical-align:top; padding-top:18px;">
            <div style="font-weight:bold;">{{ ($pihak['pln_instansi'] ?? '') !== '' ? $pihak['pln_instansi'] : 'PT PLN (PERSERO)' }}</div>
            <div style="font-weight:bold;">{{ ($pihak['pln_unit'] ?? '') !== '' ? $pihak['pln_unit'] : '..............................' }}</div>
            <div style="height:66px;"></div>
            <div style="font-weight:bold; text-decoration:underline;">{{ ($pihak['pln_nama'] ?? '') !== '' ? $pihak['pln_nama'] : '(………………………)' }}</div>
            <div style="font-weight:bold;">{{ mb_strtoupper((string) ($pihak['pln_jabatan'] ?? '')) }}</div>
        </td>
    </tr>
</table>
