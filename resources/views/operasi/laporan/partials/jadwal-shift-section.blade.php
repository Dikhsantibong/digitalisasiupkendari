{{-- 1. Jadwal shift operator (#sec-4-1) — pulls Kerja Shift & Non Shift from Operator (/operator/absensi). --}}
@php
    $days = $shiftOperator['days'] ?? [];
    $shiftEmployees = $shiftOperator['employees'] ?? [];
    $nonShiftEmployees = $shiftOperator['non_shift_employees'] ?? [];
    $codes = $shiftOperator['codes'] ?? [];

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
        'hadir' => '&#10003;',
        'terlambat' => '&#10003;',
        'tidak_hadir' => '&#10007;',
        'menunggu' => '&#8226;',
        'di_luar_jadwal' => '&#9679;',
    ];

    $recapCols = ['P' => 'P', 'S' => 'S', 'M' => 'M', 'OFF' => 'OFF', 'SKT' => 'SKT', 'I' => 'I', 'A' => 'A', 'C' => 'C'];

    $groups = [];
    if (! empty($shiftEmployees)) {
        $groups[] = ['label' => 'KERJA SHIFT', 'employees' => $shiftEmployees];
    }
    if (! empty($nonShiftEmployees)) {
        $groups[] = ['label' => 'NON SHIFT', 'employees' => $nonShiftEmployees];
    }
@endphp
<div class="op-section op-landscape" id="sec-4-1">
    @include('operasi.laporan.partials.kop', $kop + ['title' => 'JADWAL SHIFT OPERATOR'])

    <div class="op-part-title">V. LAPORAN OPERASI</div>
    <div class="op-sub-title">1. Jadwal Shift Operator — {{ $periodLabel }}</div>

    @if(empty($groups))
        @include('operasi.laporan.partials.no-data', ['message' => 'Belum ada jadwal shift operator untuk periode ini.'])
    @else
        @foreach($groups as $group)
            <div class="op-h3" style="margin: 6px 0 3px;">{{ $group['label'] }}</div>
            <table class="op-data op-grid">
                <thead>
                    <tr>
                        <th rowspan="2" style="width: 18px;">No</th>
                        <th rowspan="2" style="width: 112px;">Nama</th>
                        <th rowspan="2" style="width: 28px;">Regu</th>
                        <th colspan="{{ count($days) }}">Tanggal</th>
                        @foreach($recapCols as $recapLabel)
                            <th rowspan="2" style="width: 16px;">{{ $recapLabel }}</th>
                        @endforeach
                        <th rowspan="2" style="width: 22px;">Hadir</th>
                        <th rowspan="2" style="width: 24px;">Tdk Hadir</th>
                        <th rowspan="2" style="width: 28px;">% Hadir</th>
                    </tr>
                    <tr>
                        @foreach($days as $day)
                            <th class="{{ $day['is_weekend'] || $day['is_holiday'] ? 'op-day-off' : '' }}">{{ $day['day'] }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach($group['employees'] as $idx => $employee)
                        <tr>
                            <td class="c">{{ $idx + 1 }}</td>
                            <td class="op-name">{{ $employee['name'] }}</td>
                            <td class="c">{{ $employee['regu'] ?? '—' }}</td>
                            @foreach($days as $day)
                                @php
                                    $code = $employee['cells'][$day['day']] ?? null;
                                    [$bg, $fg] = $code ? ($colors[$code] ?? ['#ffffff', '#000000']) : [null, null];
                                    $status = $employee['status'][$day['day']] ?? null;
                                    if ($status === 'tidak_hadir' && ($bg === '#ffffff' || $bg === null)) {
                                        $bg = '#ffe4e6';
                                    }
                                    $classes = trim('c'.(! $code && ($day['is_weekend'] || $day['is_holiday']) ? ' op-day-off' : '').($status === 'tidak_hadir' ? ' op-absent' : ''));
                                @endphp
                                <td class="{{ $classes }}" @if($code) style="background: {{ $bg }}; color: {{ $fg }}; font-weight: bold;" @endif>{{ $code ?? '' }}@if($status && isset($statusMarks[$status]))<span class="op-mark op-mark-{{ $status }}" @if($code && in_array($code, ['S', 'M', 'OFF', 'C', 'A'], true)) style="background: #fff; padding: 0 1px;" @endif>{!! $statusMarks[$status] !!}</span>@endif</td>
                            @endforeach
                            @foreach(array_keys($recapCols) as $recapCode)
                                <td class="c">{{ $employee['recap'][$recapCode] ?? 0 }}</td>
                            @endforeach
                            <td class="c" style="font-weight: bold; color: #047857;">{{ $employee['hadir'] ?? 0 }}</td>
                            <td class="c" style="font-weight: bold; color: {{ ($employee['tidak_hadir'] ?? 0) > 0 ? '#be123c' : '#555' }};">{{ $employee['tidak_hadir'] ?? 0 }}</td>
                            <td class="c">{{ ($employee['percent'] ?? null) !== null ? number_format($employee['percent'] * 100, 1, ',', '.').'%' : '-' }}</td>
                        </tr>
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
                </div>
            @endif
            Kehadiran dari absen masuk akun operator:
            <span class="op-mark op-mark-hadir">&#10003;</span> hadir
            &nbsp;<span class="op-mark op-mark-terlambat">&#10003;</span> hadir terlambat
            &nbsp;<span class="op-mark op-mark-tidak_hadir">&#10007;</span> tidak hadir (jadwal kerja tanpa absen)
            &nbsp;<span class="op-mark op-mark-di_luar_jadwal">&#9679;</span> absen di luar jadwal.
            % Hadir = jadwal kerja (P/S/M) yang diabsen &divide; jadwal kerja yang sudah lewat.
        </div>
    @endif
</div>
