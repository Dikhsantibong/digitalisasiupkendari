{{-- Jadwal Meeting Konsolidasi Program & Laporan JPT, in the layout of the jadwal meeting of the other bagian. --}}
@extends('project-leader.partials.sheet', [
    'signed' => true,
    'orientation' => 'landscape',
    'lines' => ["JASA PENDUKUNG TEKNIS {$site} KIT", mb_strtoupper($unit->name), 'LAPORAN PROJECT', $heading],
])

@section('styles')
    .meeting th { background-color: #ed7d31; color: #fff; font-size: 6pt; padding: 2px 1px; }
    .meeting td { font-size: 6.2pt; padding: 3px 1px; text-align: center; }
    .meeting .uraian { text-align: left; font-weight: bold; padding-left: 4px; }
    .meeting .libur { background-color: #fee2e2; }
    .meeting .rencana { background-color: #fef3c7; font-weight: bold; }
    .meeting .realisasi { background-color: #d1fae5; font-weight: bold; }
@endsection

@section('content')
    <table class="data meeting">
        <thead>
            <tr>
                <th rowspan="2" style="width: 3%;">NO</th>
                <th rowspan="2" style="width: 19%;">AGENDA MEETING</th>
                <th rowspan="2" style="width: 7%;">{{ mb_strtoupper($period) }}</th>
                @foreach ($days as $day)
                    <th>{{ $day['dow'] }}</th>
                @endforeach
                <th rowspan="2" style="width: 4.6%;">TARGET</th>
                <th rowspan="2" style="width: 5.4%;">REALISASI</th>
                <th rowspan="2" style="width: 4.6%;">KINERJA</th>
                <th rowspan="2" style="width: 10%;">KETERANGAN</th>
            </tr>
            <tr>
                @foreach ($days as $day)
                    <th>{{ $day['day'] }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $row)
                @php
                    $done = count($row['realisasi'] ?? []);
                    $target = (int) ($row['target'] ?? 0) ?: count($row['rencana'] ?? []);
                @endphp
                @foreach (['rencana' => 'RENCANA', 'realisasi' => 'REALISASI'] as $kind => $label)
                    <tr>
                        @if ($loop->first)
                            <td rowspan="2">{{ $loop->parent->iteration }}</td>
                            <td rowspan="2" class="uraian">{{ $row['uraian'] }}</td>
                        @endif
                        <td class="b">{{ $label }}</td>
                        @foreach ($days as $day)
                            @php $marked = in_array($day['day'], $row[$kind] ?? [], true); @endphp
                            <td class="{{ $marked ? $kind : ($day['is_red'] ? 'libur' : '') }}">{{ $marked ? '1' : '' }}</td>
                        @endforeach
                        @if ($loop->first)
                            <td rowspan="2" class="b">{{ $target ?: '' }}</td>
                            <td rowspan="2" class="b">{{ $done }}</td>
                            <td rowspan="2" class="b">{{ $target > 0 ? round($done / $target * 100).'%' : '-' }}</td>
                            <td rowspan="2">{{ $row['keterangan'] ?? '' }}</td>
                        @endif
                    </tr>
                @endforeach
            @empty
                <tr><td colspan="{{ 7 + count($days) }}">Belum ada jadwal meeting untuk periode ini.</td></tr>
            @endforelse
        </tbody>
    </table>
@endsection
