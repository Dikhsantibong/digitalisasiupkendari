{{-- Formasi Tenaga Kerja: the regu one person per line, other fungsi with all of their people under one number (WorkforceRoster). --}}
@extends('project-leader.partials.sheet', [
    'orientation' => 'portrait',
    'lines' => ["JASA PENDUKUNG TEKNIK {$site} KIT", 'PT. PLN NUSANTARA POWER', 'INTEGRATED MANAGEMENT SYSTEM', 'FORMASI TENAGA KERJA'],
])

@section('styles')
    .formasi th { font-size: 7.5pt; }
    .formasi td { font-size: 7.5pt; padding: 3px 5px; }
    .formasi .unit { color: #7030a0; font-size: 8.5pt; }
    .formasi .jumlah { background-color: #fce4d6; text-align: center; font-weight: bold; }
@endsection

@section('content')
    <div class="periode">PERIODE : {{ mb_strtoupper($period) }}</div>
    <table class="data formasi">
        <thead>
            <tr>
                <th rowspan="4" style="width: 6%;">NO.</th>
                <th rowspan="4" style="width: 32%;">URAIAN / FUNGSI</th>
                <th colspan="3" class="unit">TENAGA KERJA {{ mb_strtoupper($unit->name) }}</th>
            </tr>
            <tr>
                <th rowspan="3" style="width: 34%;">NAMA TENAGA KERJA</th>
                <th style="width: 10%;">JUMLAH</th>
                <th rowspan="3" style="width: 18%;">KETERANGAN</th>
            </tr>
            <tr><th class="jumlah">JPT</th></tr>
            <tr><th class="jumlah">{{ $year }}</th></tr>
        </thead>
        <tbody>
            @forelse ($formasi as $fungsi)
                @foreach ($fungsi['employees'] as $employee)
                    <tr>
                        @if ($loop->first)
                            <td class="c" rowspan="{{ count($fungsi['employees']) }}">{{ $fungsi['no'] }}</td>
                            <td rowspan="{{ count($fungsi['employees']) }}">{{ $fungsi['uraian'] }}</td>
                        @endif
                        <td>{{ mb_strtoupper($employee->name) }}{{ $fungsi['uraian'] === 'Leader Shift' ? ' (Leader Shift)' : '' }}</td>
                        <td class="jumlah">1</td>
                        <td>{{ $employee->unit_id !== $unit->id ? mb_strtoupper((string) $employee->unit?->name) : '' }}</td>
                    </tr>
                @endforeach
            @empty
                <tr><td colspan="5" class="c">Belum ada pegawai aktif di unit ini.</td></tr>
            @endforelse
            <tr>
                <td colspan="3" class="b" style="text-align: right;">TOTAL</td>
                <td class="jumlah">{{ $total }}</td>
                <td></td>
            </tr>
        </tbody>
    </table>
@endsection
