{{-- 12. Laporan 5S5R (#sec-4-14) — rekap bulanan Program 5S 5R Pengoperasian KIT (input harian per shift):
     matriks pelaksanaan per program × tanggal, ringkasan per shift, temuan kondisi Kurang Baik/Rusak & tindak lanjut,
     serta rencana vs realisasi Jadwal 5S5R. Lembar harian lengkap berfoto dilampirkan otomatis saat Unduh PDF.
     Data: OperasiDailyRecaps::program5s5r(). --}}
@php
    $hasInput = (bool) ($recap['has_input'] ?? false);
    $days = $recap['days'] ?? [];
    $programs = $recap['programs'] ?? [];
    $shifts = $recap['shifts'] ?? [];
    $temuan = $recap['temuan'] ?? [];
    $jadwal = $recap['jadwal'] ?? [];
    $totals = $recap['totals'] ?? [];
@endphp
<div class="op-section op-landscape" id="sec-4-14">
    @include('operasi.laporan.partials.kop', $kop + ['title' => 'LAPORAN 5S5R'])

    <div class="op-sub-title">12. Laporan Pelaksanaan 5S5R — {{ $periodLabel }}</div>

    @if(! $hasInput && empty($jadwal))
        @include('operasi.laporan.partials.no-data', ['message' => 'Belum ada pelaksanaan 5S5R pada periode ini.'])
    @else
        @if($hasInput)
            <div class="op-h3">A. Matriks Pelaksanaan Program 5S 5R per Tanggal <span class="op-muted">(angka = jumlah shift yang melaksanakan)</span></div>
            <table class="op-data op-grid">
                <thead>
                    <tr>
                        <th rowspan="2" style="width: 18px;">No</th>
                        <th rowspan="2" style="width: 78px;">Program</th>
                        <th colspan="{{ count($days) }}">Tanggal</th>
                        <th rowspan="2" style="width: 30px;">Target (hari)</th>
                        <th rowspan="2" style="width: 34px;">Realisasi (hari)</th>
                        <th rowspan="2" style="width: 34px;">Pelaksanaan (shift)</th>
                        <th rowspan="2" style="width: 30px;">Kinerja</th>
                    </tr>
                    <tr>
                        @foreach($days as $day)
                            <th class="{{ $day['is_weekend'] ? 'op-day-off' : '' }}">{{ $day['day'] }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach($programs as $idx => $p)
                        <tr>
                            <td class="c">{{ $idx + 1 }}</td>
                            <td class="op-name"><strong>{{ $p['label'] }}</strong> <span class="op-muted">({{ $p['istilah'] }})</span></td>
                            @foreach($days as $day)
                                @php $count = $p['per_day'][$day['day']] ?? 0; @endphp
                                <td class="c{{ $count > 0 ? ' op-done' : '' }}">{{ $count > 0 ? $count : '' }}</td>
                            @endforeach
                            <td class="c">{{ $p['target'] }}</td>
                            <td class="c">{{ $p['realisasi'] }}</td>
                            <td class="c">{{ $p['pelaksanaan'] }}</td>
                            <td class="c"><strong>{{ $p['kinerja'] }}%</strong></td>
                        </tr>
                    @endforeach
                    <tr class="total">
                        <td colspan="{{ 2 + count($days) }}" class="c">TOTAL / RATA-RATA KINERJA</td>
                        <td class="c">{{ $totals['target'] ?? 0 }}</td>
                        <td class="c">{{ $totals['realisasi'] ?? 0 }}</td>
                        <td class="c">{{ $totals['pelaksanaan'] ?? 0 }}</td>
                        <td class="c">{{ $totals['kinerja'] ?? 0 }}%</td>
                    </tr>
                </tbody>
            </table>

            <table class="op-layout">
                <tr>
                    <td style="width: 52%; padding-right: 10px;">
                        <div class="op-h3">B. Ringkasan Pelaksanaan per Shift</div>
                        <table class="op-data">
                            <thead>
                                <tr>
                                    <th>Shift</th>
                                    <th>Hari Terlaksana</th>
                                    <th>Program Terisi</th>
                                    <th>Kondisi Akhir Baik</th>
                                    <th>Kurang Baik</th>
                                    <th>Rusak</th>
                                    <th>Foto Eviden</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($shifts as $s)
                                    <tr>
                                        <td>Shift {{ $s['shift'] }}</td>
                                        <td class="c">{{ $s['hari'] }}</td>
                                        <td class="c">{{ $s['program'] }}</td>
                                        <td class="c">{{ $s['kondisi']['Baik'] ?? 0 }}</td>
                                        <td class="c">{{ $s['kondisi']['Kurang Baik'] ?? 0 }}</td>
                                        <td class="c">{{ $s['kondisi']['Rusak'] ?? 0 }}</td>
                                        <td class="c">{{ $s['foto'] }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </td>
                    <td style="width: 48%;">
                        @if(! empty($jadwal))
                            <div class="op-h3">C. Rekapitulasi Jadwal Pelaksanaan 5S5R (Rencana vs Realisasi)</div>
                            @include('operasi.laporan.partials.program-5s5r-jadwal-table', ['jadwal' => $jadwal])
                        @endif
                    </td>
                </tr>
            </table>
        @elseif(! empty($jadwal))
            <div class="op-h3">Rekapitulasi Jadwal Pelaksanaan 5S5R (Rencana vs Realisasi)</div>
            @include('operasi.laporan.partials.program-5s5r-jadwal-table', ['jadwal' => $jadwal])
        @endif

        @if($hasInput)
            <div class="op-h3" style="margin-top: 10px;">D. Temuan Kondisi Kurang Baik / Rusak &amp; Tindak Lanjut</div>
            @if(empty($temuan))
                <p class="op-muted" style="margin: 2px 0 6px;">Tidak ada temuan kondisi Kurang Baik / Rusak pada periode ini.</p>
            @else
                <table class="op-data">
                    <thead>
                        <tr>
                            <th style="width: 22px;">No</th>
                            <th style="width: 82px;">Tanggal</th>
                            <th style="width: 40px;">Shift</th>
                            <th style="width: 50px;">Program</th>
                            <th style="width: 110px;">PIC</th>
                            <th style="width: 56px;">Kondisi Awal</th>
                            <th style="width: 120px;">Tindakan</th>
                            <th style="width: 44px;">Progres</th>
                            <th style="width: 56px;">Kondisi Akhir</th>
                            <th>Keterangan</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($temuan as $idx => $t)
                            <tr>
                                <td class="c">{{ $idx + 1 }}</td>
                                <td class="c">{{ $t['tanggal'] }}</td>
                                <td class="c">{{ $t['shift'] }}</td>
                                <td>{{ $t['program'] }}</td>
                                <td>{{ $t['pic'] !== '' ? $t['pic'] : '-' }}</td>
                                <td class="c">{{ $t['kondisi_awal'] !== '' ? $t['kondisi_awal'] : '-' }}</td>
                                <td>{{ $t['tindakan'] !== '' ? $t['tindakan'] : '-' }}</td>
                                <td class="c">{{ $t['progres'] !== '' ? $t['progres'] : '-' }}</td>
                                <td class="c">{{ $t['kondisi_akhir'] !== '' ? $t['kondisi_akhir'] : '-' }}</td>
                                <td>{{ $t['keterangan'] !== '' ? $t['keterangan'] : '-' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif

            <p class="op-lampiran-note">Lembar harian Program 5S 5R Pengoperasian KIT (seluruh shift per hari{{ ($totals['foto'] ?? 0) > 0 ? ' beserta '.$totals['foto'].' foto eviden' : '' }}) dilampirkan pada bagian <strong>VI. Lampiran</strong> dan digabung otomatis saat dokumen diunduh sebagai PDF.</p>
        @endif
    @endif
</div>
