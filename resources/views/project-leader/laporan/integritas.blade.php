{{--
    A lembar of the Laporan Integritas Layanan Publik.

    @var string $sheet  key in ProjectLeaderSheets
    @var array<string, string|null> $counts  Keterangan line => status it counts (null = all)
--}}
@extends('project-leader.partials.sheet', [
    'signed' => true,
    'orientation' => 'landscape',
    'kopColor' => '#0070c0',
    'lines' => ["JASA PENDUKUNG TEKNIS - {$site}", 'PLN NP UP KENDARI - '.mb_strtoupper($unit->name), $heading],
])

@php
    use App\Support\Indonesian;
    use App\Support\ProjectLeaderSheets;
    use Illuminate\Support\Carbon;

    // The status only feeds the counts below the table.
    $columns = collect(ProjectLeaderSheets::SHEETS[$sheet]['columns'])->reject(fn (array $column): bool => $column['key'] === 'status');
    $width = fn (array $column): float => round($column['width'] / $columns->sum('width') * 96, 2);
@endphp

@section('styles')
    .integritas { table-layout: fixed; }
    .integritas th { background-color: #0070c0; font-size: 7pt; padding: 6px 3px; }
    .integritas td { font-size: 7pt; padding: 5px 4px; word-wrap: break-word; }
    .integritas .nihil td { height: 52px; text-align: center; }
    .kop .logo { background-color: #fff; }
    .jumlah td { font-size: 7.5pt; padding: 2px 6px 2px 0; }
@endsection

@section('content')
    <div class="periode">{{ mb_strtoupper($period) }}</div>
    <table class="data integritas">
        <thead>
            <tr>
                <th style="width: 4%;">NO</th>
                @foreach ($columns as $column)
                    <th style="width: {{ $width($column) }}%;">{{ mb_strtoupper($column['label']) }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $row)
                <tr>
                    <td class="c">{{ $loop->iteration }}</td>
                    @foreach ($columns as $column)
                        <td class="{{ $column['type'] === 'multiline' ? '' : 'c' }}">{!! nl2br(e($column['type'] === 'date' && filled($row[$column['key']] ?? null) ? Indonesian::longDate(Carbon::parse($row[$column['key']])) : ($row[$column['key']] ?? ''))) !!}</td>
                    @endforeach
                </tr>
            @empty
                <tr class="nihil">
                    <td>1</td>
                    @foreach ($columns as $column)
                        <td>{{ $column['key'] === 'tanggal' ? '' : 'NIHIL' }}</td>
                    @endforeach
                </tr>
            @endforelse
        </tbody>
    </table>
@endsection

@section('counts')
    <table class="jumlah">
        <tr><td class="b">Keterangan :</td><td class="b">Jumlah</td></tr>
        @foreach ($counts as $label => $status)
            @php $number = $status === null ? count($rows) : collect($rows)->where('status', $status)->count(); @endphp
            <tr><td>{{ $label }} :</td><td>{{ $number ?: 'NIHIL' }}</td></tr>
        @endforeach
    </table>
@endsection
