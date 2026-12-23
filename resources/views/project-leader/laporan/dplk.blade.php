{{-- Kepesertaan DPLK from Master Pegawai; every rekening is at BNI Simponi. --}}
@extends('project-leader.partials.sheet', [
    'orientation' => 'portrait',
    'lines' => ['DPLK KARYAWAN PT MITRA KARYA PRIMA', mb_strtoupper($unit->name)],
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
                <th rowspan="2" style="width: 17%;">UNIT</th>
                <th colspan="2">REKENING BANK BNI SIMPONI</th>
                <th rowspan="2" style="width: 18%;">KET</th>
            </tr>
            <tr>
                <th style="width: 16%;">BANK</th>
                <th style="width: 17%;">NO. REKENING</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($employees as $employee)
                @php $registered = filled($employee->dplk_account_number); @endphp
                <tr>
                    <td class="c">{{ $loop->iteration }}</td>
                    <td>{{ mb_strtoupper($employee->name) }}</td>
                    <td class="c">{{ mb_strtoupper((string) $employee->unit?->name) }}</td>
                    <td class="c">{{ $registered ? 'BNI SIMPONI' : '' }}</td>
                    <td class="c">{{ $employee->dplk_account_number }}</td>
                    <td class="{{ $registered ? 'aktif' : 'c' }}">{{ $registered ? 'AKTIF' : 'BELUM TERDAFTAR' }}</td>
                </tr>
            @endforeach
            <tr>
                <td colspan="5" class="b" style="text-align: right;">TOTAL</td>
                <td class="c b">{{ $employees->count() }} KARYAWAN</td>
            </tr>
        </tbody>
    </table>
@endsection
