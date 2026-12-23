{{-- Struktur Organisasi of the tenaga kerja, drawn from Master Pegawai: the Project Leader over the bagian. --}}
@extends('project-leader.partials.sheet', [
    'orientation' => 'landscape',
    'lines' => ["JASA PENDUKUNG TEKNIS {$site} KIT", mb_strtoupper($unit->name), 'LAPORAN PROJECT', 'STRUKTUR ORGANISASI'],
])

@php
    $columns = $chart['columns'];
    $count = max(1, count($columns));
    $width = round(100 / $count, 3);
@endphp

@section('styles')
    .bagan { width: 100%; table-layout: fixed; }
    .bagan td { vertical-align: top; text-align: center; padding: 0; }
    .kotak { border: 1px solid #002060; padding: 4px 5px; text-align: center; }
    .kotak .nama { font-weight: bold; font-size: 7pt; }
    .kotak .jabatan { font-size: 6pt; }
    .pimpinan { width: 240px; margin: 0 auto; background-color: #002060; color: #fff; }
    .pimpinan .nama { font-size: 8.5pt; }
    .kepala { background-color: #ddebf7; }
    .judul-bagian { background-color: #f8cbad; border: 1px solid #002060; border-bottom: none; font-weight: bold; font-size: 7pt; padding: 3px; text-align: center; }
    .garis { width: 1px; height: 12px; background-color: #002060; margin: 0 auto; font-size: 0; line-height: 0; }
    .rel { height: 1px; background-color: #002060; font-size: 0; line-height: 0; }
    .isi { padding: 0 3px; }
    .anggota { border: 1px solid #8ea9db; margin-top: 3px; padding: 2.5px 3px; font-size: 6.2pt; line-height: 1.15; text-align: center; }
    .anggota .jabatan { font-size: 5.4pt; color: #333; }
    .anggota .regu { font-weight: bold; }
@endsection

@section('content')
    <div class="kotak pimpinan" style="margin-top: 6px;">
        <div class="nama">{{ $chart['leader'] ? mb_strtoupper($chart['leader']->name) : '(...................................)' }}</div>
        <div class="jabatan">Project Leader</div>
    </div>
    <div class="garis"></div>
    {{-- The line across runs from the middle of the first bagian to the middle of the last. --}}
    <div class="rel" style="margin: 0 {{ round($width / 2, 3) }}%;"></div>
    <table class="bagan">
        <tr>
            @foreach ($columns as $column)
                <td style="width: {{ $width }}%;">
                    <div class="garis"></div>
                    <div class="isi">
                        <div class="judul-bagian">{{ mb_strtoupper($column['title']) }}</div>
                        <div class="kotak kepala">
                            <div class="nama">{{ $column['head'] ? mb_strtoupper($column['head']->name) : '-' }}</div>
                            <div class="jabatan">{{ $column['head']?->position ?? 'Belum ada koordinator' }}</div>
                        </div>
                        @foreach ($column['members'] as $member)
                            <div class="anggota">{{ $member['name'] }}<div class="jabatan">{{ $member['note'] }}</div></div>
                        @endforeach
                        @foreach ($column['regu'] as $regu => $names)
                            <div class="anggota">
                                <div class="regu">Regu {{ $regu }}</div>
                                @foreach ($names as $name)
                                    <div>{{ $name }}</div>
                                @endforeach
                            </div>
                        @endforeach
                    </div>
                </td>
            @endforeach
        </tr>
    </table>
@endsection
