{{-- Jadwal Perencanaan Administrasi Program / Kegiatan KIT, per bagian. A target or keterangan written only on the first line of a kegiatan covers all of its lines. --}}
@extends('project-leader.partials.sheet', [
    'signed' => true,
    'orientation' => 'portrait',
    'lines' => ["JASA PENDUKUNG TEKNIS {$site} KIT", mb_strtoupper($unit->name), 'LAPORAN PROJECT', $heading],
])

@php
    use App\Support\ProjectLeaderSheets;

    // A numbered line opens a kegiatan, the lines without a number belong to it.
    $perBagian = collect($rows)->groupBy('bagian');
    $bagian = collect(ProjectLeaderSheets::BAGIAN)->intersectByKeys($perBagian)->map(function (string $title, string $key) use ($perBagian) {
        $lines = $perBagian[$key];
        $kegiatan = [];
        foreach ($lines as $line) {
            if ($kegiatan === [] || filled($line['no'] ?? null)) {
                $kegiatan[] = [];
            }
            $kegiatan[array_key_last($kegiatan)][] = $line;
        }

        return $kegiatan;
    });
    $merged = fn (array $lines, array $keys): bool => count($lines) > 1
        && collect($lines)->skip(1)->every(fn (array $line): bool => collect($keys)->every(fn (string $key): bool => blank($line[$key] ?? null)));
    $roman = ['I', 'II', 'III', 'IV'];
@endphp

@section('styles')
    .administrasi th { background-color: #002060; color: #fff; font-size: 6.2pt; padding: 3px 2px; }
    .administrasi td { font-size: 5.7pt; padding: 1.4px 2px; line-height: 1.12; }
    .kop .judul { font-size: 8.5pt; }
    .administrasi .bagian td { background-color: #f8cbad; font-weight: bold; font-size: 6.6pt; padding: 3px; }
    .administrasi .centang { color: #7030a0; text-align: center; font-size: 7pt; line-height: 1; }
@endsection

@section('content')
    {{-- Every bagian on its own page: dompdf cannot draw a merged cell across pages. --}}
    @foreach ($bagian as $key => $kegiatan)
        <table class="data administrasi" @unless ($loop->first) style="page-break-before: always;" @endunless>
            <thead>
                <tr>
                    <th rowspan="2" style="width: 4%;">NO</th>
                    <th rowspan="2" style="width: 36%;">URAIAN KEGIATAN</th>
                    <th colspan="4">{{ mb_strtoupper($period) }}</th>
                    <th colspan="3">TARGET</th>
                    <th rowspan="2" style="width: 19%;">KET.</th>
                </tr>
                <tr>
                    @foreach (ProjectLeaderSheets::WEEKS as $week)
                        <th style="width: 4.5%;">{{ $week }}</th>
                    @endforeach
                    <th style="width: 4%;">JML</th>
                    <th style="width: 8%;">FREQ</th>
                    <th style="width: 11%;">WAKTU</th>
                </tr>
            </thead>
            <tbody>
                <tr class="bagian">
                    <td class="c">{{ $roman[$loop->index] }}.</td>
                    <td colspan="9">{{ ProjectLeaderSheets::BAGIAN[$key] }}</td>
                </tr>
                @foreach ($kegiatan as $lines)
                    @php
                        $oneTarget = $merged($lines, ['jumlah', 'frekuensi', 'waktu']);
                        $oneNote = $merged($lines, ['keterangan']);
                    @endphp
                    @foreach ($lines as $line)
                        <tr>
                            <td class="c">{{ $line['no'] ?? '' }}</td>
                            <td>{!! nl2br(e($line['uraian'] ?? '')) !!}</td>
                            @foreach (array_keys(ProjectLeaderSheets::WEEKS) as $week)
                                <td class="centang">{!! filled($line[$week] ?? null) ? '&#10003;' : '' !!}</td>
                            @endforeach
                            @if (! $oneTarget || $loop->first)
                                @foreach (['jumlah', 'frekuensi', 'waktu'] as $column)
                                    <td class="c" @if ($oneTarget) rowspan="{{ count($lines) }}" @endif>{{ $line[$column] ?? '' }}</td>
                                @endforeach
                            @endif
                            @if (! $oneNote || $loop->first)
                                <td class="c" @if ($oneNote) rowspan="{{ count($lines) }}" @endif>{{ $line['keterangan'] ?? '' }}</td>
                            @endif
                        </tr>
                    @endforeach
                @endforeach
            </tbody>
        </table>
    @endforeach
@endsection
