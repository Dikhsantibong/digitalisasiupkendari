{{--
    Rincian Tenaga Kerja of UP Kendari and the open pembangkit (user,
    2026-12-29), from Master Pegawai: the Data Tenaga Kerja table of the user's
    format per unit.

    @var list<array{name: string, employees: \Illuminate\Support\Collection<int, \App\Models\Employee>}> $groups
--}}
@extends('project-leader.partials.sheet', [
    'orientation' => 'landscape',
    'lines' => ['PLN NUSANTARA POWER UP KENDARI', 'KOORDINATOR PROJECT', 'RINCIAN TENAGA KERJA'],
])

@section('styles')
    @include('project-leader.partials.tenaga-kerja-styles')
    .unit-judul { font-weight: bold; font-size: 8pt; margin: 8px 0 3px; page-break-after: avoid; }
@endsection

@section('content')
    <div class="periode">PER TANGGAL : {{ mb_strtoupper($period) }}</div>
    @foreach ($groups as $group)
        <div class="unit-judul">{{ mb_strtoupper($group['name']) }} ({{ count($group['employees']) }} ORANG)</div>
        @include('project-leader.partials.tenaga-kerja-table', ['employees' => $group['employees']])
    @endforeach
@endsection
