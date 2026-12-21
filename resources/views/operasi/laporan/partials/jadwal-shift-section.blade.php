{{-- 1. Jadwal shift operator (#sec-4-1) — Kerja Shift & Non Shift from Operator (/operator/absensi), styled like that page's sheet. --}}
@php
    $days = $shiftOperator['days'] ?? [];
    $shiftEmployees = $shiftOperator['employees'] ?? [];
    $nonShiftEmployees = $shiftOperator['non_shift_employees'] ?? [];
    $codes = $shiftOperator['codes'] ?? [];

    // Same colours as CODE_STYLE on operator/absensi/index.tsx.
    $colors = [
        'P' => ['#ffffff', '#0f172a'],
        'S' => ['#0ea5e9', '#ffffff'],
        'M' => ['#94a3b8', '#ffffff'],
        'OFF' => ['#dc2626', '#ffffff'],
        'C' => ['#000000', '#ffffff'],
        'SKT' => ['#67e8f9', '#083344'],
        'I' => ['#bae6fd', '#082f49'],
        'A' => ['#404040', '#ffffff'],
    ];

    $statusMarks = [
        'hadir' => '&#10004;',
        'terlambat' => '&#10004;',
        'tidak_hadir' => '&#10008;',
        'menunggu' => '&#8226;',
        'di_luar_jadwal' => '&#9679;',
    ];

    $recapCols = ['P' => 'Pagi', 'S' => 'Sore', 'M' => 'Malam', 'OFF' => 'Off', 'SKT' => 'Sakit', 'I' => 'Izin', 'A' => 'Alpha', 'C' => 'Cuti'];
    $dayShort = ['Minggu' => 'Min', 'Senin' => 'Sen', 'Selasa' => 'Sel', 'Rabu' => 'Rab', 'Kamis' => 'Kam', 'Jumat' => 'Jum', 'Sabtu' => 'Sab'];

    $groups = [];
    if (! empty($shiftEmployees)) {
        $groups[] = ['label' => 'KERJA SHIFT', 'employees' => $shiftEmployees];
    }
    if (! empty($nonShiftEmployees)) {
        $groups[] = ['label' => 'NON SHIFT', 'employees' => $nonShiftEmployees];
    }

    // More people than one sheet holds: Non Shift starts on its own sheet (with the
    // header), so its heading is never left alone at the foot of the page.
    $sheets = array_sum(array_map(fn (array $group): int => count($group['employees']), $groups)) > 20
        ? array_map(fn (array $group): array => [$group], $groups)
        : [$groups];

    // Column widths as a share of the page, so the sheet always fits A4 landscape.
    $widthTotal = 16 + 50 + 62 + 112 + 16 * max(count($days), 1) + 23 * count($recapCols) + 22 * 2 + 26;
    $w = fn (int $px): string => round($px / $widthTotal * 100, 3).'%';
    $isSatSun = fn (array $day): bool => (bool) ($day['is_sat_sun'] ?? $day['is_weekend'] ?? false);
    $dayHeader = fn (array $day): string => ! empty($day['is_holiday']) ? 'op-js-holiday' : ($isSatSun($day) ? 'op-js-weekend' : 'op-js-day');
    $dataColumns = count($days) + count($recapCols) + 3;
@endphp
<div class="op-section op-landscape" id="sec-4-1">
    @include('operasi.laporan.partials.kop', $kop + ['title' => 'JADWAL SHIFT OPERATOR'])

    <div class="op-part-title">V. LAPORAN OPERASI</div>
    <div class="op-sub-title">1. Jadwal Shift Operator — {{ $periodLabel }}</div>

    @if(empty($groups))
        @include('operasi.laporan.partials.no-data', ['message' => 'Belum ada jadwal shift operator untuk periode ini.'])
    @else
        @php $number = 0; @endphp
        @foreach($sheets as $sheetGroups)
        <table class="op-js" @if(! $loop->first) style="page-break-before: always;" @endif>
            <thead>
                <tr>
                    <th rowspan="2" class="op-js-purple" style="width: {{ $w(16) }};">No</th>
                    <th rowspan="2" style="width: {{ $w(50) }};">NIP</th>
                    <th rowspan="2" style="width: {{ $w(62) }};">Jabatan</th>
                    <th rowspan="2" class="op-js-purple" style="width: {{ $w(112) }};">Nama</th>
                    @foreach($days as $day)
                        <th class="op-js-dow {{ $dayHeader($day) }}" style="width: {{ $w(16) }};">{{ $dayShort[$day['name'] ?? ''] ?? ($day['dow'] ?? '') }}</th>
                    @endforeach
                    <th colspan="{{ count($recapCols) }}">Rekap Jadwal</th>
                    <th colspan="2" class="op-js-attend">Kehadiran (Absen)</th>
                    <th rowspan="2" class="op-js-pct" style="width: {{ $w(26) }};">% Hadir</th>
                </tr>
                <tr class="op-js-num">
                    @foreach($days as $day)
                        <th class="{{ $dayHeader($day) }}">{{ str_pad((string) $day['day'], 2, '0', STR_PAD_LEFT) }}</th>
                    @endforeach
                    @foreach($recapCols as $recapCode => $recapLabel)
                        @php [$bg, $fg] = $colors[$recapCode]; @endphp
                        <th class="op-js-recap" style="width: {{ $w(23) }}; background: {{ $bg }}; color: {{ $fg }};">{{ $recapLabel }}</th>
                    @endforeach
                    <th class="op-js-hadir" style="width: {{ $w(22) }};">Hadir</th>
                    <th class="op-js-absen" style="width: {{ $w(22) }};">Tdk Hadir</th>
                </tr>
            </thead>
            <tbody>
                @foreach($sheetGroups as $group)
                    <tr>
                        <td colspan="4" class="op-js-group">{{ $group['label'] }} <span>· {{ count($group['employees']) }} ORANG</span></td>
                        <td colspan="{{ $dataColumns }}" class="op-js-group"></td>
                    </tr>
                    @foreach($group['employees'] as $employee)
                        @php $number++; @endphp
                        <tr>
                            <td>{{ $number }}</td>
                            <td class="op-js-left op-js-nip">{{ $employee['nip'] ?? '—' }}</td>
                            <td class="op-js-left">{{ $employee['position'] ?? '—' }}</td>
                            <td class="op-js-name">{{ $employee['name'] }}@if(! empty($employee['regu'])) <span class="op-js-badge op-js-regu">Regu {{ $employee['regu'] }}</span>@endif @if(! empty($employee['is_shift_leader']))<span class="op-js-badge op-js-leader">Leader</span>@endif</td>
                            @foreach($days as $day)
                                @php
                                    $code = $employee['cells'][$day['day']] ?? null;
                                    [$bg, $fg] = $code ? ($colors[$code] ?? ['#ffffff', '#000000']) : [null, null];
                                    $status = $employee['status'][$day['day']] ?? null;
                                    $mark = $statusMarks[$status] ?? null;
                                    $classes = trim(
                                        ($code ? 'op-js-code' : (! empty($day['is_holiday']) ? 'op-js-off-holiday' : ($isSatSun($day) ? 'op-js-off-weekend' : '')))
                                        .($status === 'tidak_hadir' ? ' op-js-absent op-absent' : '')
                                        .($mark !== null ? ' op-js-marked' : ''),
                                    );
                                @endphp
                                <td class="{{ $classes }}" @if($code) style="background: {{ $bg }}; color: {{ $fg }};" @endif>{{ $code ?? '' }}@if($mark !== null)<div class="op-js-mark op-js-mark-{{ $status }}">{!! $mark !!}</div>@endif</td>
                            @endforeach
                            @foreach(array_keys($recapCols) as $recapCode)
                                <td>{{ $employee['recap'][$recapCode] ?? 0 }}</td>
                            @endforeach
                            <td style="background: #ecfdf5; color: #065f46; font-weight: bold;">{{ $employee['hadir'] ?? 0 }}</td>
                            @php $tidakHadir = (int) ($employee['tidak_hadir'] ?? 0); @endphp
                            <td style="font-weight: bold; {{ $tidakHadir > 0 ? 'background: #fff1f2; color: #be123c;' : 'color: #64748b;' }}">{{ $tidakHadir }}</td>
                            @php $percent = isset($employee['percent']) && $employee['percent'] !== null ? $employee['percent'] * 100 : null; @endphp
                            <td style="font-weight: bold; {{ $percent === null ? 'color: #64748b;' : ($percent >= 70 ? 'background: #ecfdf5; color: #047857;' : 'background: #fff1f2; color: #be123c;') }}">{{ $percent === null ? '—' : number_format($percent, 1, ',', '.').'%' }}</td>
                        </tr>
                    @endforeach
                @endforeach
            </tbody>
        </table>
        @endforeach

        <div class="op-legend">
            @if(! empty($codes))
                <div style="margin-bottom: 2px;">
                    @foreach($codes as $c)
                        @php [$bg, $fg] = $colors[$c['code']] ?? ['#ffffff', '#000000']; @endphp
                        <span style="margin-right: 6px;"><span class="op-shift-chip" style="background: {{ $bg }}; color: {{ $fg }};">{{ $c['code'] }}</span> {{ $c['label'] }}</span>
                    @endforeach
                    <span style="margin-right: 6px;"><span class="op-shift-chip" style="background: #fcd34d; color: #451a03;">&nbsp;&nbsp;</span> Sabtu / Minggu</span>
                    <span><span class="op-shift-chip" style="background: #dc2626; color: #fff;">&nbsp;&nbsp;</span> Hari libur</span>
                </div>
            @endif
            Kehadiran dari absen masuk akun operator:
            <span class="op-js-key op-js-mark-hadir">&#10004;</span> hadir
            &nbsp;<span class="op-js-key op-js-mark-terlambat">&#10004;</span> hadir terlambat
            &nbsp;<span class="op-js-key op-js-mark-tidak_hadir">&#10008;</span> tidak hadir (jadwal kerja tanpa absen)
            &nbsp;<span class="op-js-key op-js-mark-di_luar_jadwal">&#9679;</span> absen di luar jadwal
            &nbsp;<span class="op-js-key op-js-mark-menunggu">&#8226;</span> hari ini, belum absen.
            % Hadir = jadwal kerja (P/S/M) yang diabsen &divide; jadwal kerja yang sudah lewat.
        </div>
    @endif
</div>
