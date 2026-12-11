{{-- PDF rekap Formulir PdM (Laporan Pengukuran Kualitas Pelumas / Vibrasi, user 2026-12-11) — data: App\Services\Pdm\PdmFormulirRecap. --}}
@extends('pdm.input.layouts.form')

@php
    $columns = $recap['columns'];
    $groupNames = collect($columns)->pluck('group')->filter()->unique()->values();
    $hasUnits = collect($columns)->contains(fn ($c) => ! empty($c['unit']));
@endphp

@section('content')
    <style>
        .recap { width: 100%; border-collapse: collapse; table-layout: auto; }
        .recap th, .recap td { border: 1px solid #000; padding: 2px 3px; font-size: 7px; vertical-align: middle; }
        .recap thead th { background: #ffeb84; font-weight: bold; text-align: center; }
        .recap thead tr.units th { background: #fff6c7; font-weight: normal; font-size: 6.5px; }
        .recap td.c { text-align: center; }
        .recap td.machine { font-weight: bold; text-align: center; }
        .recap td.notes { font-size: 6.5px; white-space: pre-line; }
        .recap-summary { font-size: 7.5px; margin: 2px 0 4px 0; }
    </style>

    <div class="recap-summary">
        Rekap {{ $recap['formulir_title'] }}: {{ count($recap['groups']) }} formulir · {{ $recap['machines'] }} mesin.
    </div>

    <table class="recap">
        <thead>
            <tr>
                <th rowspan="{{ $hasUnits ? 3 : 2 }}" style="width: 16px;">No</th>
                <th rowspan="{{ $hasUnits ? 3 : 2 }}" style="width: 60px;">Mesin</th>
                <th rowspan="{{ $hasUnits ? 3 : 2 }}" style="width: 50px;">Tanggal Uji</th>
                @foreach ($columns as $i => $col)
                    @if (empty($col['group']))
                        <th rowspan="2">{{ $col['label'] }}</th>
                    @elseif ($i === 0 || ($columns[$i - 1]['group'] ?? null) !== $col['group'])
                        <th colspan="{{ collect($columns)->where('group', $col['group'])->count() }}">{{ $col['group'] }}</th>
                    @endif
                @endforeach
                <th rowspan="{{ $hasUnits ? 3 : 2 }}" style="width: 120px;">Status / Kesimpulan</th>
            </tr>
            <tr>
                @foreach ($columns as $col)
                    @if (! empty($col['group']))
                        <th>{{ $col['label'] }}</th>
                    @endif
                @endforeach
            </tr>
            @if ($hasUnits)
                <tr class="units">
                    @foreach ($columns as $col)
                        <th>{{ $col['unit'] ?? '' }}</th>
                    @endforeach
                </tr>
            @endif
        </thead>
        <tbody>
            @forelse ($recap['groups'] as $g => $group)
                @php $span = max(1, count($group['rows'])); @endphp
                @foreach ($group['rows'] ?: [[]] as $r => $row)
                    <tr>
                        @if ($r === 0)
                            <td rowspan="{{ $span }}" class="c">{{ $g + 1 }}</td>
                            <td rowspan="{{ $span }}" class="machine">{{ $group['machine'] }}</td>
                            <td rowspan="{{ $span }}" class="c">{{ $group['date_label'] }}</td>
                        @endif
                        @foreach ($columns as $col)
                            <td class="{{ ($col['align'] ?? '') === 'c' ? 'c' : '' }}">{{ $row[$col['key']] ?? '' }}</td>
                        @endforeach
                        @if ($r === 0)
                            <td rowspan="{{ $span }}" class="notes">@foreach ($group['notes'] as $note)<b>{{ $note['label'] }}:</b> {{ $note['text'] }}@if (! $loop->last)

@endif @endforeach</td>
                        @endif
                    </tr>
                @endforeach
            @empty
                <tr>
                    <td colspan="{{ count($columns) + 4 }}" class="c" style="padding: 12px;">
                        Belum ada {{ $recap['formulir_title'] }} pada periode ini.
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>
@endsection
