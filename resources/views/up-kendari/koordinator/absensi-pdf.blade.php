{{--
    Rekap Absensi Tenaga Kerja of a month (user, 2026-12-29): UP Kendari and the
    open pembangkit, one line per pegawai under their unit
    (KoordinatorWorkforce::attendance).

    @var list<array<string, mixed>> $groups
    @var array<string, int|null> $totals
--}}
@extends('project-leader.partials.sheet', [
    'orientation' => 'portrait',
    'lines' => ['PLN NUSANTARA POWER UP KENDARI', 'KOORDINATOR PROJECT', 'REKAP ABSENSI TENAGA KERJA'],
])

@php
    $counts = ['jadwal_kerja' => 'JADWAL KERJA', 'hadir' => 'HADIR', 'terlambat' => 'TERLAMBAT', 'tidak_hadir' => 'TIDAK HADIR', 'sakit' => 'SAKIT', 'izin' => 'IZIN', 'cuti' => 'CUTI', 'alpha' => 'ALPHA'];
    $percent = fn (?int $value): string => $value === null ? '-' : $value.'%';
@endphp

@section('styles')
    .rekap { table-layout: fixed; }
    .rekap th { background-color: #5b9bd5; color: #fff; font-size: 5.6pt; padding: 3px 1px; }
    .rekap td { font-size: 6.8pt; padding: 2.5px 3px; word-wrap: break-word; }
    .rekap .unit td { background-color: #ddebf7; font-weight: bold; }
    .rekap .total td { background-color: #fce4d6; font-weight: bold; }
    .catatan { font-size: 6.5pt; margin-top: 5px; }
@endsection

@section('content')
    <div class="periode">PERIODE : {{ mb_strtoupper($period) }}</div>
    <table class="data rekap">
        <thead>
            <tr>
                <th style="width: 4%;">NO</th>
                <th style="width: 21%;">NAMA</th>
                <th style="width: 17%;">JABATAN</th>
                <th style="width: 8.5%;">KELOMPOK</th>
                @foreach ($counts as $key => $label)
                    <th style="width: {{ $key === 'terlambat' ? 7 : 5.2 }}%;">{{ $label }}</th>
                @endforeach
                <th style="width: 6.1%;">% HADIR</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($groups as $group)
                <tr class="unit">
                    <td colspan="4">{{ mb_strtoupper($group['unit']['name']) }} ({{ $group['totals']['pegawai'] }} orang)</td>
                    @foreach (array_keys($counts) as $key)
                        <td class="c">{{ $group['totals'][$key] }}</td>
                    @endforeach
                    <td class="c">{{ $percent($group['totals']['percent']) }}</td>
                </tr>
                @forelse ($group['employees'] as $employee)
                    <tr>
                        <td class="c">{{ $loop->iteration }}</td>
                        <td>{{ $employee['name'] }}</td>
                        <td>{{ $employee['position'] }}{{ $employee['regu'] ? ' (Regu '.$employee['regu'].')' : '' }}</td>
                        <td class="c">{{ $employee['group_label'] }}</td>
                        @foreach (array_keys($counts) as $key)
                            <td class="c">{{ $employee[$key] }}</td>
                        @endforeach
                        <td class="c">{{ $percent($employee['percent']) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="13" class="c">Belum ada pegawai pada jadwal unit ini.</td></tr>
                @endforelse
            @endforeach
            @if (count($groups) > 1)
                <tr class="total">
                    <td colspan="4">JUMLAH SELURUH UNIT ({{ $totals['pegawai'] }} orang)</td>
                    @foreach (array_keys($counts) as $key)
                        <td class="c">{{ $totals[$key] }}</td>
                    @endforeach
                    <td class="c">{{ $percent($totals['percent']) }}</td>
                </tr>
            @endif
        </tbody>
    </table>
    <div class="catatan">Hadir dihitung dari absen masuk akun pegawai. % hadir = jadwal kerja yang diabsen dibagi jadwal kerja yang sudah lewat.</div>
@endsection
