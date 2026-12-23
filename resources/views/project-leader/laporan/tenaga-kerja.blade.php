{{-- Data Tenaga Kerja: Master Pegawai of the unit, in the order of the Formasi. An expired sertifikat is orange, a valid one green. --}}
@extends('project-leader.partials.sheet', [
    'orientation' => 'landscape',
    'lines' => ["JASA PENDUKUNG TEKNIK {$site} - KIT UP KENDARI", mb_strtoupper($unit->name), 'LAPORAN PROJECT', 'DATA TENAGA KERJA'],
])

@section('styles')
    .pegawai { table-layout: fixed; }
    .pegawai th { background-color: #5b9bd5; color: #fff; font-size: 5.8pt; }
    .pegawai td { font-size: 5.6pt; padding: 3px; word-wrap: break-word; }
    .pegawai .selang { background-color: #ddebf7; }
    .pegawai .berlaku { background-color: #00b050; }
    .pegawai .kadaluarsa { background-color: #ffc000; }
@endsection

@section('content')
    <table class="data pegawai">
        <thead>
            <tr>
                <th style="width: 2.5%;">NO</th>
                <th style="width: 10.5%;">NAMA KARYAWAN</th>
                <th style="width: 6%;">NIP / NID</th>
                <th style="width: 9%;">JABATAN</th>
                <th style="width: 6%;">STATUS KONTRAK TK</th>
                <th style="width: 12%;">ALAMAT</th>
                <th style="width: 8.5%;">NO KTP</th>
                <th style="width: 8.5%;">NO NPWP</th>
                <th style="width: 9%;">EMAIL</th>
                <th style="width: 6.5%;">NO HP</th>
                <th style="width: 10%;">SERTIFIKAT</th>
                <th style="width: 5%;">IJAZAH</th>
                <th style="width: 6.5%;">KETERANGAN</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($employees as $employee)
                @php
                    $certificates = $employee->certificates->map(fn ($certificate): array => [
                        'name' => $certificate->name,
                        'tone' => match (true) {
                            $certificate->valid_until === null => '',
                            $certificate->valid_until->toDateString() < $today => 'kadaluarsa',
                            default => 'berlaku',
                        },
                    ]);
                    // One colour for the whole cell when every sertifikat has the same state.
                    $tone = $certificates->pluck('tone')->unique()->count() === 1 ? $certificates[0]['tone'] : '';
                    $band = $loop->even ? 'selang' : '';
                @endphp
                <tr>
                    <td class="c {{ $band }}">{{ $loop->iteration }}</td>
                    <td class="b {{ $band }}">{{ $employee->name }}</td>
                    <td class="c {{ $band }}">{{ $employee->nip }}</td>
                    <td class="{{ $band }}">{{ $employee->position }}</td>
                    <td class="c {{ $band }}">{{ mb_strtoupper(str_replace('_', ' ', (string) $employee->contract_status?->value)) }}</td>
                    <td class="{{ $band }}">{{ $employee->address }}</td>
                    <td class="c {{ $band }}">{{ $employee->id_card_number }}</td>
                    <td class="c {{ $band }}">{{ $employee->npwp }}</td>
                    <td class="{{ $band }}">{{ $employee->personal_email }}</td>
                    <td class="c {{ $band }}">{{ $employee->phone }}</td>
                    <td class="{{ $tone ?: $band }}">
                        @foreach ($certificates as $certificate)
                            <div class="{{ $tone === '' ? $certificate['tone'] : '' }}">{{ $certificate['name'] }}{{ $certificate['tone'] === 'kadaluarsa' ? ' (Kadaluarsa)' : '' }}</div>
                        @endforeach
                    </td>
                    <td class="c {{ $band }}">{{ $employee->education_level === \App\Enums\EducationLevel::Sma ? 'SMA/SMK' : mb_strtoupper((string) $employee->education_level?->value) }}</td>
                    <td class="{{ $band }}">{{ $employee->notes }}</td>
                </tr>
            @empty
                <tr><td colspan="13" class="c">Belum ada pegawai aktif di unit ini.</td></tr>
            @endforelse
        </tbody>
    </table>
@endsection
