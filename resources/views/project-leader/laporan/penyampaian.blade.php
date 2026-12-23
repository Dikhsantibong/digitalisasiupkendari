{{-- Jadwal Penyampaian Laporan Project: rencana = the 1st after the period, realisasi = the day the report was diajukan. --}}
@extends('project-leader.partials.sheet', [
    'orientation' => 'landscape',
    'lines' => ["JASA PENDUKUNG TEKNIS {$site} KIT", mb_strtoupper($unit->name), 'LAPORAN PROJECT', 'JADWAL PENYAMPAIAN LAPORAN PROJECT'],
])

@section('styles')
    .penyampaian th { background-color: #00b0f0; font-size: 7pt; }
    .penyampaian td { font-size: 7pt; padding: 5px 4px; }
    .penyampaian .rencana { background-color: #ffff00; text-align: center; font-weight: bold; }
    .penyampaian .realisasi { background-color: #00b050; text-align: center; font-weight: bold; }
@endsection

@section('content')
    <div class="periode">PERIODE : {{ mb_strtoupper($period) }}</div>
    <table class="data penyampaian">
        <thead>
            <tr>
                <th rowspan="2" style="width: 4%;">NO</th>
                <th rowspan="2" style="width: 24%;">URAIAN</th>
                <th rowspan="2" style="width: 8%;">TARGET</th>
                @foreach (['JAN', 'FEB', 'MAR', 'APR', 'MEI', 'JUN', 'JUL', 'AGU', 'SEP', 'OKT', 'NOV', 'DES'] as $name)
                    <th>{{ $name }}</th>
                @endforeach
                <th rowspan="2" style="width: 8%;">KET.</th>
            </tr>
            <tr><th colspan="12">TANGGAL</th></tr>
        </thead>
        <tbody>
            @foreach (['rencana' => 'RENCANA', 'realisasi' => 'REALISASI'] as $kind => $label)
                <tr>
                    @if ($loop->first)
                        <td rowspan="2" class="c">1</td>
                        <td rowspan="2">LAPORAN PROJECT {{ mb_strtoupper($unit->name) }} ({{ str_replace('SITE', 'KIT', $site) }})</td>
                    @endif
                    <td class="{{ $kind }}">{{ $label }}</td>
                    @foreach (range(1, 12) as $column)
                        <td class="{{ isset($penyampaian[$kind][$column]) ? $kind : '' }}">{{ $penyampaian[$kind][$column] ?? '' }}</td>
                    @endforeach
                    @if ($loop->first)
                        <td rowspan="2"></td>
                    @endif
                </tr>
            @endforeach
        </tbody>
    </table>
@endsection
