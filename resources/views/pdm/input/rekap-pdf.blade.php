{{-- PDF rekap Formulir PdM (Laporan Pengukuran Kualitas Pelumas / Vibrasi, user 2026-12-11) — data: App\Services\Pdm\PdmFormulirRecap. --}}
@extends('pdm.input.layouts.form')

@php
    $columns = $recap['columns'];
    $colCount = count($columns);
    $hasGroups = collect($columns)->contains(fn ($c) => ! empty($c['group']));
    $hasUnits = collect($columns)->contains(fn ($c) => ! empty($c['unit']));
    $isBlockLayout = ($recap['source'] ?? '') === 'vibration'
        || collect($recap['groups'])->contains(fn (array $g): bool => count($g['rows'] ?? []) > 2);

    $blockWidthMap = [
        'point' => 10,
        'v_max' => 10,
        'v_min' => 10,
        'v_avg' => 10,
        'h_max' => 10,
        'h_min' => 10,
        'h_avg' => 10,
        'notes' => 30,
    ];
    $blockColWidths = [];
    if ($colCount > 0) {
        $allMapped = collect($columns)->every(fn ($c) => isset($blockWidthMap[$c['key']]));
        if ($allMapped) {
            $totalWeight = collect($columns)->sum(fn ($c) => $blockWidthMap[$c['key']]);
            $acc = 0.0;
            foreach ($columns as $i => $c) {
                $w = $i === $colCount - 1
                    ? round(100 - $acc, 2)
                    : round(($blockWidthMap[$c['key']] / $totalWeight) * 100, 2);
                $blockColWidths[] = $w;
                $acc += $w;
            }
        } else {
            $each = round(100 / $colCount, 2);
            $acc = 0.0;
            foreach ($columns as $i => $c) {
                $w = $i === $colCount - 1 ? round(100 - $acc, 2) : $each;
                $blockColWidths[] = $w;
                $acc += $w;
            }
        }
    }

    $flatWidthMap = [
        'tanggal' => 6.5,
        'tbn' => 5.0,
        'water_content' => 5.5,
        'viscosity_40' => 4.5,
        'viscosity_100' => 4.5,
        'aw_additive' => 5.5,
        'glycol' => 4.5,
        'nitration' => 5.5,
        'oxidation' => 5.5,
        'soot' => 4.5,
        'sulfation' => 5.5,
        'keterangan' => 9.5,
    ];
    $flatDataBudget = 66.5;
    $flatColWidths = [2.5, 7.5, 6.5];
    if ($colCount > 0) {
        $allFlatMapped = collect($columns)->every(fn ($c) => isset($flatWidthMap[$c['key']]));
        $acc = 0.0;
        if ($allFlatMapped) {
            $totalWeight = collect($columns)->sum(fn ($c) => $flatWidthMap[$c['key']]);
            foreach ($columns as $i => $c) {
                $w = $i === $colCount - 1
                    ? round($flatDataBudget - $acc, 2)
                    : round(($flatWidthMap[$c['key']] / $totalWeight) * $flatDataBudget, 2);
                $flatColWidths[] = $w;
                $acc += $w;
            }
        } else {
            $each = round($flatDataBudget / $colCount, 2);
            foreach ($columns as $i => $c) {
                $w = $i === $colCount - 1 ? round($flatDataBudget - $acc, 2) : $each;
                $flatColWidths[] = $w;
                $acc += $w;
            }
        }
    }
    $flatColWidths[] = 17.0;
@endphp

@section('content')
    <style>
        .recap { width: 100%; border-collapse: collapse; table-layout: fixed; }
        .recap th, .recap td { border: 1px solid #000; padding: 2px 3px; font-size: 7px; vertical-align: middle; word-wrap: break-word; overflow-wrap: break-word; }
        .recap-flat th, .recap-flat td { font-size: 6.2px; padding: 2px 2px; }
        .recap thead th { background: #163a5f; color: #fff; font-weight: bold; text-align: center; }
        .recap thead tr.recap-subhead th { background: #1e4b7a; color: #fff; font-size: 6.5px; }
        .recap thead tr.units th { background: #e2e8f0; color: #0f172a; font-weight: normal; font-size: 6px; }
        .recap thead tr.recap-group-banner th { background: #0f2942; color: #fff; text-align: left; padding: 3px 5px; font-size: 7.5px; }
        .recap-group-meta { font-weight: normal; font-size: 6.5px; color: #dbeafe; }
        .recap tbody tr:nth-child(even) td { background: #f8fafc; }
        .recap tbody tr.recap-notes-row td { background: #f1f5f9; font-size: 6.5px; text-align: left; padding: 3px 5px; white-space: pre-line; }
        .recap td.c { text-align: center; }
        .recap td.machine { font-weight: bold; text-align: center; }
        .recap td.notes { font-size: 6.2px; white-space: pre-line; }
        .recap td.recap-cont { border-top-color: #cbd5e1; color: #94a3b8; }
        .recap-group { margin-bottom: 7px; }
        .recap-keep { page-break-inside: avoid; break-inside: avoid; }
        .recap-summary { font-size: 7.5px; margin: 2px 0 5px 0; color: #1e293b; }
    </style>

    <div class="recap-summary">
        Rekap {{ $recap['formulir_title'] }}: {{ count($recap['groups']) }} formulir · {{ $recap['machines'] }} mesin.
    </div>

    @if ($isBlockLayout)
        @forelse ($recap['groups'] as $g => $group)
            @php
                $metaLine = ! empty($group['meta'])
                    ? collect($group['meta'])->map(fn ($m) => $m['label'].': '.$m['value'])->implode(' · ')
                    : '';
            @endphp
            <div class="recap-group{{ count($group['rows']) <= 22 ? ' recap-keep' : '' }}">
                <table class="recap recap-block">
                    <colgroup>
                        @foreach ($blockColWidths as $pct)
                            <col style="width: {{ $pct }}%;">
                        @endforeach
                    </colgroup>
                    <thead>
                        <tr class="recap-group-banner">
                            <th colspan="{{ $colCount }}">
                                #{{ $g + 1 }}. {{ $group['machine'] }} &nbsp;—&nbsp; Tanggal Uji: {{ $group['date_label'] }}@if ($metaLine !== '') <span class="recap-group-meta">&nbsp;·&nbsp; {{ $metaLine }}</span>@endif
                            </th>
                        </tr>
                        <tr>
                            @foreach ($columns as $i => $col)
                                @if (empty($col['group']))
                                    <th rowspan="{{ ($hasGroups ? 2 : 1) + ($hasUnits && empty($col['unit']) ? 1 : 0) }}">{{ $col['label'] }}</th>
                                @elseif ($i === 0 || ($columns[$i - 1]['group'] ?? null) !== $col['group'])
                                    <th colspan="{{ collect($columns)->where('group', $col['group'])->count() }}">{{ $col['group'] }}</th>
                                @endif
                            @endforeach
                        </tr>
                        @if ($hasGroups)
                            <tr class="recap-subhead">
                                @foreach ($columns as $col)
                                    @if (! empty($col['group']))
                                        <th>{{ $col['label'] }}</th>
                                    @endif
                                @endforeach
                            </tr>
                        @endif
                        @if ($hasUnits)
                            <tr class="units">
                                @foreach ($columns as $col)
                                    @if (! empty($col['group']) || ! empty($col['unit']))
                                        <th>{{ $col['unit'] ?? '' }}</th>
                                    @endif
                                @endforeach
                            </tr>
                        @endif
                    </thead>
                    <tbody>
                        @foreach ($group['rows'] ?: [[]] as $row)
                            <tr>
                                @foreach ($columns as $col)
                                    <td class="{{ ($col['align'] ?? '') === 'c' ? 'c' : '' }}">{{ $row[$col['key']] ?? '' }}</td>
                                @endforeach
                            </tr>
                        @endforeach
                        @if (! empty($group['notes']))
                            <tr class="recap-notes-row">
                                <td colspan="{{ $colCount }}">@foreach ($group['notes'] as $note)<b>{{ $note['label'] }}:</b> {{ $note['text'] }}@if (! $loop->last) &nbsp;|&nbsp; @endif @endforeach</td>
                            </tr>
                        @endif
                    </tbody>
                </table>
            </div>
        @empty
            <table class="recap recap-block">
                <colgroup>
                    @foreach ($blockColWidths as $pct)
                        <col style="width: {{ $pct }}%;">
                    @endforeach
                </colgroup>
                <thead>
                    <tr>
                        @foreach ($columns as $i => $col)
                            @if (empty($col['group']))
                                <th rowspan="{{ ($hasGroups ? 2 : 1) + ($hasUnits && empty($col['unit']) ? 1 : 0) }}">{{ $col['label'] }}</th>
                            @elseif ($i === 0 || ($columns[$i - 1]['group'] ?? null) !== $col['group'])
                                <th colspan="{{ collect($columns)->where('group', $col['group'])->count() }}">{{ $col['group'] }}</th>
                            @endif
                        @endforeach
                    </tr>
                    @if ($hasGroups)
                        <tr class="recap-subhead">
                            @foreach ($columns as $col)
                                @if (! empty($col['group']))
                                    <th>{{ $col['label'] }}</th>
                                @endif
                            @endforeach
                        </tr>
                    @endif
                    @if ($hasUnits)
                        <tr class="units">
                            @foreach ($columns as $col)
                                @if (! empty($col['group']) || ! empty($col['unit']))
                                    <th>{{ $col['unit'] ?? '' }}</th>
                                @endif
                            @endforeach
                        </tr>
                    @endif
                </thead>
                <tbody>
                    <tr>
                        <td colspan="{{ $colCount }}" class="c" style="padding: 12px;">
                            Belum ada {{ $recap['formulir_title'] }} pada periode ini.
                        </td>
                    </tr>
                </tbody>
            </table>
        @endforelse
    @else
        <table class="recap recap-flat">
            <colgroup>
                @foreach ($flatColWidths as $pct)
                    <col style="width: {{ $pct }}%;">
                @endforeach
            </colgroup>
            <thead>
                <tr>
                    <th rowspan="{{ $hasUnits ? 3 : 2 }}">No</th>
                    <th rowspan="{{ $hasUnits ? 3 : 2 }}">Mesin</th>
                    <th rowspan="{{ $hasUnits ? 3 : 2 }}">Tanggal Uji</th>
                    @foreach ($columns as $i => $col)
                        @if (empty($col['group']))
                            <th rowspan="2">{{ $col['label'] }}</th>
                        @elseif ($i === 0 || ($columns[$i - 1]['group'] ?? null) !== $col['group'])
                            <th colspan="{{ collect($columns)->where('group', $col['group'])->count() }}">{{ $col['group'] }}</th>
                        @endif
                    @endforeach
                    <th rowspan="{{ $hasUnits ? 3 : 2 }}">Status / Kesimpulan</th>
                </tr>
                <tr class="recap-subhead">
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
                    @foreach ($group['rows'] ?: [[]] as $r => $row)
                        <tr>
                            @if ($r === 0)
                                <td class="c">{{ $g + 1 }}</td>
                                <td class="machine">{{ $group['machine'] }}</td>
                                <td class="c">{{ $group['date_label'] }}</td>
                            @else
                                <td class="c recap-cont"></td>
                                <td class="c recap-cont"></td>
                                <td class="c recap-cont"></td>
                            @endif
                            @foreach ($columns as $col)
                                <td class="{{ ($col['align'] ?? '') === 'c' ? 'c' : '' }}">{{ $row[$col['key']] ?? '' }}</td>
                            @endforeach
                            @if ($r === 0)
                                <td class="notes">@foreach ($group['notes'] as $note)<b>{{ $note['label'] }}:</b> {{ $note['text'] }}@if (! $loop->last)

@endif @endforeach</td>
                            @else
                                <td class="notes recap-cont"></td>
                            @endif
                        </tr>
                    @endforeach
                @empty
                    <tr>
                        <td colspan="{{ $colCount + 4 }}" class="c" style="padding: 12px;">
                            Belum ada {{ $recap['formulir_title'] }} pada periode ini.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    @endif
@endsection
