{{-- 11. Pembuatan Patrol Check (#sec-4-12) — rekap bulanan Patrol Check Mesin per mesin + daftar temuan Tidak Normal.
     Form lengkap per mesin beserta eviden foto dilampirkan otomatis saat Unduh PDF (Lampiran). Data: OperasiDailyRecaps::patrolCheck(). --}}
@php
    $machines = $patrol['machines'] ?? [];
    $temuan = $patrol['temuan'] ?? [];
    $totals = $patrol['totals'] ?? [];
    $pct = fn ($v): string => $v === null ? '-' : number_format((float) $v, 1, ',', '.').'%';
@endphp
<div class="op-section op-landscape" id="sec-4-12">
    @include('operasi.laporan.partials.kop', $kop + ['title' => 'PEMBUATAN PATROL CHECK'])

    <div class="op-sub-title">11. Pembuatan Patrol Check — {{ $periodLabel }}</div>

    @if(empty($machines))
        @include('operasi.laporan.partials.no-data', ['message' => 'Belum ada Patrol Check Mesin yang diisi pada periode ini.'])
    @else
        <div class="op-h3">A. Rekapitulasi Patrol Check per Mesin</div>
        <table class="op-data">
            <thead>
                <tr>
                    <th style="width: 24px;">No</th>
                    <th>Mesin</th>
                    <th style="width: 92px;">Format</th>
                    <th style="width: 58px;">Hari Diperiksa</th>
                    <th style="width: 64px;">Jumlah Pemeriksaan</th>
                    <th style="width: 58px;">Item Normal (N)</th>
                    <th style="width: 66px;">Item Tidak Normal (TN)</th>
                    <th style="width: 52px;">% Normal</th>
                    <th style="width: 44px;">Lanjut FLM</th>
                    <th style="width: 44px;">Lanjut CM</th>
                    <th>Catatan</th>
                </tr>
            </thead>
            <tbody>
                @foreach($machines as $idx => $m)
                    <tr>
                        <td class="c">{{ $idx + 1 }}</td>
                        <td><strong>{{ $m['nama'] }}</strong></td>
                        <td class="c">{{ $m['format'] }}</td>
                        <td class="c">{{ $m['hari'] }}</td>
                        <td class="c">{{ $m['pemeriksaan'] }}</td>
                        <td class="c">{{ $m['normal'] }}</td>
                        <td class="c" @if($m['tidak_normal'] > 0) style="color: #b91c1c; font-weight: bold;" @endif>{{ $m['tidak_normal'] }}</td>
                        <td class="c">{{ $pct($m['persen_normal']) }}</td>
                        <td class="c">{{ $m['flm'] }}</td>
                        <td class="c">{{ $m['cm'] }}</td>
                        <td>{{ $m['catatan'] !== '' ? $m['catatan'] : '-' }}</td>
                    </tr>
                @endforeach
                <tr class="total">
                    <td colspan="4" class="c">TOTAL</td>
                    <td class="c">{{ $totals['pemeriksaan'] ?? 0 }}</td>
                    <td class="c">{{ $totals['normal'] ?? 0 }}</td>
                    <td class="c">{{ $totals['tidak_normal'] ?? 0 }}</td>
                    <td class="c">{{ $pct($totals['persen_normal'] ?? null) }}</td>
                    <td class="c">{{ $totals['flm'] ?? 0 }}</td>
                    <td class="c">{{ $totals['cm'] ?? 0 }}</td>
                    <td></td>
                </tr>
            </tbody>
        </table>

        <div class="op-h3" style="margin-top: 10px;">B. Temuan Tidak Normal (TN) &amp; Tindak Lanjut</div>
        @if(empty($temuan))
            <p class="op-muted" style="margin: 2px 0 6px;">Tidak ada temuan Tidak Normal (TN) pada periode ini — seluruh item yang diperiksa dalam kondisi Normal.</p>
        @else
            <table class="op-data">
                <thead>
                    <tr>
                        <th style="width: 24px;">No</th>
                        <th style="width: 78px;">Tanggal</th>
                        <th style="width: 84px;">Shift / Jam</th>
                        <th style="width: 96px;">Petugas</th>
                        <th style="width: 96px;">Mesin</th>
                        <th style="width: 150px;">Komponen</th>
                        <th>Uraian / Catatan</th>
                        <th style="width: 58px;">Tindak Lanjut</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($temuan as $idx => $t)
                        <tr>
                            <td class="c">{{ $idx + 1 }}</td>
                            <td class="c">{{ $t['tanggal'] }}</td>
                            <td class="c">{{ $t['shift'] !== '' ? $t['shift'] : '-' }}</td>
                            <td>{{ $t['petugas'] !== '' ? $t['petugas'] : '-' }}</td>
                            <td>{{ $t['mesin'] }}</td>
                            <td>{{ $t['komponen'] }}</td>
                            <td>{{ $t['catatan'] !== '' ? $t['catatan'] : '-' }}</td>
                            <td class="c">{{ $t['tindak_lanjut'] !== '' ? $t['tindak_lanjut'] : '-' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif

        <p class="op-lampiran-note">Form Patrol Check Mesin lengkap per mesin (seluruh pemeriksaan harian/per shift beserta eviden foto) dilampirkan pada bagian <strong>VI. Lampiran</strong> dan digabung otomatis saat dokumen diunduh sebagai PDF.</p>
    @endif
</div>
