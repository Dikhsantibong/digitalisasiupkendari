{{--
    DATA GANGGUAN PEMBANGKIT (LaporanPembangkitPages::gangguan): the gangguan
    of Kondisi Abnormal per mesin with a TOTAL per mesin.
    Params: $unit, $period_label, $groups, $totals.
--}}
@php
    $n = fn (float $v, int $d = 2): string => $v == 0 ? '-' : number_format($v, $d, ',', '.');
    $no = 0;
@endphp
<!DOCTYPE html>
<html lang="id">
<head>@include('operasi.laporan.pembangkit.head', ['title' => 'Data Gangguan - '.$unit->name, 'fontSize' => 6.4])</head>
<body>
    @include('operasi.partials.kop-pengusahaan', ['unit' => $unit])
    <div class="title">DATA GANGGUAN PEMBANGKIT</div>
    <div class="period">{{ strtoupper($unit->name) }} &bull; BULAN : {{ $period_label }}</div>
    <table class="grid">
        <thead>
            <tr>
                <th rowspan="2">NO</th>
                <th rowspan="2">NAMA MESIN</th>
                <th rowspan="2">DAYA MAMPU GROSS (MW)</th>
                <th colspan="2">START</th>
                <th colspan="2">FINISH</th>
                <th>JENIS GANGGUAN</th>
                <th colspan="2">JUMLAH JAM GANGGUAN (JAM)</th>
                <th rowspan="2">OUTAGE (MW)</th>
                <th rowspan="2">PRODUKSI HILANG (MWH)</th>
                <th colspan="2">JUMLAH GANGGUAN</th>
                <th colspan="5">GANGGUAN</th>
            </tr>
            <tr>
                <th>TANGGAL</th><th>PUKUL</th><th>TANGGAL</th><th>PUKUL</th>
                <th>FO</th>
                <th>NON OMC</th><th>OMC</th>
                <th>INT</th><th>EXT</th>
                <th>PENYEBAB</th><th>PERALATAN YANG MENGALAMI GANGGUAN</th><th>KATEGORI PERALATAN (MEKANIK / LISTRIK / INSTRUMEN)</th><th>PENANGGULANGAN</th><th>TARGET</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($groups as $group)
                @foreach ($group['events'] as $event)
                    <tr>
                        <td class="c">{{ ++$no }}</td>
                        <td>{{ $event['name'] }}</td>
                        <td class="n">{{ $n($event['mw'], 3) }}</td>
                        <td class="c">{{ $event['start']->format('d-m-Y') }}</td>
                        <td class="c">{{ $event['start_time'] ?? '-' }}</td>
                        <td class="c">{{ $event['finish']?->format('d-m-Y') ?? '-' }}</td>
                        <td class="c">{{ $event['finish']?->format('H:i') ?? '-' }}</td>
                        <td class="n">{{ $n($event['fo']) }}</td>
                        <td class="n">{{ $n($event['fo']) }}</td>
                        <td class="n">-</td>
                        <td class="n">{{ $n($event['mw'], 3) }}</td>
                        <td class="n">{{ $n($event['produksi_hilang'], 3) }}</td>
                        <td class="c">1</td>
                        <td></td>
                        <td>{{ $event['penyebab'] }}</td>
                        <td>{{ $event['peralatan'] }}</td>
                        <td class="c">{{ $event['kategori'] }}</td>
                        <td>{{ $event['penanggulangan'] }}</td>
                        <td class="{{ $event['target'] === 'OPEN' ? 'open' : 'close' }}">{{ $event['target'] }}</td>
                    </tr>
                @endforeach
                <tr class="sub">
                    <td></td>
                    <td colspan="6">TOTAL {{ strtoupper($group['name']) }}</td>
                    <td class="n">{{ $n($group['total']['fo']) }}</td>
                    <td class="n">{{ $n($group['total']['fo']) }}</td>
                    <td></td><td></td>
                    <td class="n">{{ $n($group['total']['produksi_hilang'], 3) }}</td>
                    <td class="c">{{ $n($group['total']['kali'], 0) }}</td>
                    <td colspan="6"></td>
                </tr>
            @empty
                <tr><td colspan="19" class="c">Tidak ada gangguan di Kondisi Abnormal bulan ini.</td></tr>
            @endforelse
            <tr class="total">
                <td colspan="7" class="c">TOTAL</td>
                <td class="n">{{ $n($totals['fo']) }}</td>
                <td class="n">{{ $n($totals['fo']) }}</td>
                <td></td><td></td>
                <td class="n">{{ $n($totals['produksi_hilang'], 3) }}</td>
                <td class="c">{{ $n($totals['kali'], 0) }}</td>
                <td colspan="6"></td>
            </tr>
        </tbody>
    </table>
    <div class="note">Sumber: Kondisi Abnormal (Input Laporan Project Operasi) &mdash; baris gangguan. FO = durasi gangguan; target CLOSE bila jam selesai / durasi sudah diisi. Kategori peralatan dibaca dari isian peralatan dan uraian.</div>
</body>
</html>
