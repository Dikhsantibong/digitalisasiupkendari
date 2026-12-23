{{-- Pemenuhan Hak Normatif of the tenaga kerja in the month. --}}
@extends('project-leader.partials.sheet', [
    'signed' => true,
    'orientation' => 'portrait',
    'lines' => ["JASA PENDUKUNG TEKNIS {$site} KIT", mb_strtoupper($unit->name), 'LAPORAN PROJECT', $heading],
])

@php
    use App\Support\ProjectLeaderSheets;
    use App\Support\Indonesian;
    use Illuminate\Support\Carbon;
@endphp

@section('styles')
    .hak th { background-color: #002060; color: #fff; font-size: 7pt; }
    .hak td { font-size: 7.2pt; padding: 4px 5px; }
    .hak .terpenuhi { background-color: #c6e0b4; }
    .hak .proses { background-color: #ffe699; }
    .hak .belum { background-color: #f8cbad; }
@endsection

@section('content')
    <div class="periode">PERIODE : {{ mb_strtoupper($period) }}</div>
    <table class="data hak">
        <thead>
            <tr>
                <th style="width: 6%;">NO</th>
                <th style="width: 37%;">HAK NORMATIF</th>
                <th style="width: 9%;">JUMLAH TK</th>
                <th style="width: 15%;">STATUS</th>
                <th style="width: 15%;">TANGGAL REALISASI</th>
                <th>KETERANGAN</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $row)
                <tr>
                    <td class="c">{{ $loop->iteration }}</td>
                    <td>{{ $row['uraian'] }}</td>
                    <td class="c">{{ $row['jumlah'] ?? '' }}</td>
                    <td class="c {{ $row['status'] ?? '' }}">{{ ProjectLeaderSheets::PEMENUHAN[$row['status'] ?? ''] ?? '' }}</td>
                    <td class="c">{{ filled($row['tanggal'] ?? null) ? Indonesian::longDate(Carbon::parse($row['tanggal'])) : '' }}</td>
                    <td>{{ $row['keterangan'] ?? '' }}</td>
                </tr>
            @empty
                <tr><td colspan="6" class="c">Belum ada data hak normatif untuk periode ini.</td></tr>
            @endforelse
        </tbody>
    </table>
@endsection
