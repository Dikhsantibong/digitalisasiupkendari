{{-- Data Tenaga Kerja: Master Pegawai of the unit, in the order of the Formasi. --}}
@extends('project-leader.partials.sheet', [
    'orientation' => 'landscape',
    'lines' => ["JASA PENDUKUNG TEKNIK {$site} - KIT UP KENDARI", mb_strtoupper($unit->name), 'LAPORAN PROJECT', 'DATA TENAGA KERJA'],
])

@section('styles')
    @include('project-leader.partials.tenaga-kerja-styles')
@endsection

@section('content')
    @include('project-leader.partials.tenaga-kerja-table')
@endsection
