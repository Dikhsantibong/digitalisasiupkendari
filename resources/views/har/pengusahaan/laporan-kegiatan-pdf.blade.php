{{-- Laporan Kegiatan Pemeliharaan (FMKD-314-10.3.3-A3): one page per category, the layout of pages/pengusahaan/har/laporan-kegiatan. --}}
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Laporan Kegiatan Pemeliharaan</title>
    <style>
@include('har.pengusahaan.styles')
        .judul { font-weight: bold; text-decoration: underline; }
    </style>
</head>
<body>
@foreach ($sheets as $sheet)
    <div data-sheet="{{ $sheet['name'] }}">
        @include('har.pengusahaan.kop', ['title' => $sheet['title'], 'bar' => null])
        <table class="sheet">
            <thead>
                <tr>
                    <th rowspan="2" style="width: 3%;">NO</th>
                    <th rowspan="2" style="width: 7%;">TANGGAL</th>
                    <th rowspan="2" style="width: 8%;">MESIN</th>
                    <th rowspan="2" style="width: 24%;">URAIAN KEGIATAN</th>
                    <th rowspan="2" style="width: 7%;">JENIS HAR</th>
                    <th rowspan="2" style="width: 6%;">HSL. PEK.</th>
                    <th colspan="2">MATERIAL TERPAKAI</th>
                    <th rowspan="2" style="width: 6%;">JUMLAH</th>
                    <th colspan="5">KETERANGAN</th>
                </tr>
                <tr>
                    <th style="width: 9%;">NAMA</th>
                    <th style="width: 6%;">NO. PART</th>
                    <th style="width: 4%;">DATA</th>
                    <th style="width: 5%;">NO. LH 05</th>
                    <th style="width: 5%;">{{ $sheet['sr_label'] }}</th>
                    <th style="width: 5%;">NO. TUG 9</th>
                    <th style="width: 5%;">{{ $sheet['wo_label'] }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($sheet['entries'] as $entry)
                    @php $span = max(1, count($entry['groups'])); $no = $loop->iteration; @endphp
                    @foreach ($entry['groups'] ?: [[]] as $group)
                        <tr>
                            @if ($loop->first)
                                <td rowspan="{{ $span }}" class="center">{{ $no }}</td>
                                <td rowspan="{{ $span }}" class="center">{{ $entry['activity_date'] !== '' ? \Illuminate\Support\Carbon::parse($entry['activity_date'])->format('d/m/Y') : '' }}</td>
                            @endif
                            <td class="center">{{ $group['mesin'] ?? '' }}</td>
                            <td>
                                @if (($group['judul'] ?? '') !== '')
                                    <div class="judul">{{ $group['judul'] }}</div>
                                @endif
                                @foreach ($group['uraian'] ?? [] as $line)
                                    <div>- {{ $line }}</div>
                                @endforeach
                            </td>
                            <td class="center">{{ $group['jenis_har'] ?? '' }}</td>
                            @if ($loop->first)
                                @foreach (['hasil_pekerjaan', 'material_nama', 'material_no_part', 'jumlah', 'data', 'no_lh05', 'no_sr_ba', 'no_tug9', 'no_wo_spki'] as $field)
                                    <td rowspan="{{ $span }}" class="center">{!! nl2br(e($entry[$field])) !!}</td>
                                @endforeach
                            @endif
                        </tr>
                    @endforeach
                @empty
                    <tr><td colspan="14" class="center" style="padding: 10px;">Belum ada kegiatan pada periode ini.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if (! $loop->last)
        <div class="page-break"></div>
    @endif
@endforeach
</body>
</html>
