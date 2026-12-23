{{-- Kepesertaan BPJS from Master Pegawai: a tenaga kerja with a number is AKTIF. The BPJS Kesehatan column prints once one is filled. --}}
@extends('project-leader.partials.sheet', [
    'orientation' => 'portrait',
    'lines' => ['BPJS KARYAWAN PT MITRA KARYA PRIMA', mb_strtoupper($unit->name)],
])

@section('styles')
    .peserta th { background-color: #92d050; font-size: 7.5pt; }
    .peserta td { font-size: 7.5pt; padding: 3px 5px; }
    .peserta .aktif { background-color: #ffc7ce; color: #9c0006; text-align: center; }
@endsection

@section('content')
    <table class="data peserta">
        <thead>
            <tr>
                <th rowspan="2" style="width: 6%;">NO</th>
                <th rowspan="2">NAMA</th>
                <th rowspan="2" style="width: 16%;">UNIT</th>
                <th colspan="{{ $withHealth ? 3 : 2 }}">NOMOR BPJS</th>
                <th rowspan="2" style="width: 18%;">KET</th>
            </tr>
            <tr>
                <th style="width: {{ $withHealth ? 15 : 19 }}%;">KPJ</th>
                <th style="width: {{ $withHealth ? 15 : 19 }}%;">KODE_TK</th>
                @if ($withHealth)
                    <th style="width: 15%;">KESEHATAN</th>
                @endif
            </tr>
        </thead>
        <tbody>
            @foreach ($employees as $employee)
                @php $registered = filled($employee->bpjs_kpj) || filled($employee->bpjs_health_number); @endphp
                <tr>
                    <td class="c">{{ $loop->iteration }}</td>
                    <td>{{ mb_strtoupper($employee->name) }}</td>
                    <td class="c">{{ mb_strtoupper((string) $employee->unit?->name) }}</td>
                    <td class="c">{{ $employee->bpjs_kpj }}</td>
                    <td class="c">{{ $employee->bpjs_member_code }}</td>
                    @if ($withHealth)
                        <td class="c">{{ $employee->bpjs_health_number }}</td>
                    @endif
                    <td class="{{ $registered ? 'aktif' : 'c' }}">{{ $registered ? 'AKTIF' : 'BELUM TERDAFTAR' }}</td>
                </tr>
            @endforeach
            <tr>
                <td colspan="{{ $withHealth ? 6 : 5 }}" class="b" style="text-align: right;">TOTAL</td>
                <td class="c b">{{ $employees->count() }} KARYAWAN</td>
            </tr>
        </tbody>
    </table>
@endsection
