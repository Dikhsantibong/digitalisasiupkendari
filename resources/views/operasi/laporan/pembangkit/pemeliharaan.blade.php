{{--
    DATA PEMELIHARAAN PEMBANGKIT (LaporanPembangkitPages::pemeliharaan): the
    PO / MO outages per mesin with a TOTAL per mesin.
    Params: $unit, $period_label, $groups, $totals.
--}}
@php
    $n = fn (float $v, int $d = 2): string => $v == 0 ? '-' : number_format($v, $d, ',', '.');
    $no = 0;
@endphp
<!DOCTYPE html>
<html lang="id">
<head>@include('operasi.laporan.pembangkit.head', ['title' => 'Data Pemeliharaan - '.$unit->name])</head>
<body>
    @include('operasi.partials.kop-pengusahaan', ['unit' => $unit])
    <div class="title">DATA PEMELIHARAAN PEMBANGKIT</div>
    <div class="period">{{ strtoupper($unit->name) }} &bull; BULAN : {{ $period_label }}</div>
    <table class="grid">
        <thead>
            <tr>
                <th rowspan="2">NO</th>
                <th rowspan="2">NAMA MESIN</th>
                <th rowspan="2">DAYA MAMPU GROSS (MW)</th>
                <th rowspan="2">STATUS UNIT</th>
                <th colspan="2">LEPAS</th>
                <th colspan="2">MASUK</th>
                <th rowspan="2">LAMA PEMELIHARAAN (JAM) PO</th>
                <th rowspan="2">LAMA PERBAIKAN (JAM) MOH</th>
                <th rowspan="2">OUTAGE (MW)</th>
                <th rowspan="2">PRODUKSI HILANG (MWH)</th>
                <th rowspan="2">JENIS PEMELIHARAAN</th>
                <th rowspan="2">KETERANGAN</th>
            </tr>
            <tr><th>TANGGAL</th><th>JAM</th><th>TANGGAL</th><th>JAM</th></tr>
        </thead>
        <tbody>
            @forelse ($groups as $group)
                @foreach ($group['events'] as $event)
                    <tr>
                        <td class="c">{{ ++$no }}</td>
                        <td>{{ $group['name'] }}</td>
                        <td class="n">{{ $n($event['mw'], 3) }}</td>
                        <td class="c">{{ $event['status'] }}</td>
                        <td class="c">{{ $event['lepas']->format('d-m-Y') }}</td>
                        <td class="c">{{ $event['lepas_jam'] ?? '-' }}</td>
                        <td class="c">{{ $event['masuk']->format('d-m-Y') }}</td>
                        <td class="c">{{ $event['masuk_jam'] ?? '-' }}</td>
                        <td class="n">{{ $n($event['po']) }}</td>
                        <td class="n">{{ $n($event['moh']) }}</td>
                        <td class="n">{{ $n($event['mw'], 3) }}</td>
                        <td class="n">{{ $n($event['produksi_hilang'], 3) }}</td>
                        <td>{{ $event['jenis'] }}</td>
                        <td></td>
                    </tr>
                @endforeach
                <tr class="sub">
                    <td></td>
                    <td colspan="7">TOTAL {{ strtoupper($group['name']) }}</td>
                    <td class="n">{{ $n($group['total']['po']) }}</td>
                    <td class="n">{{ $n($group['total']['moh']) }}</td>
                    <td></td>
                    <td class="n">{{ $n($group['total']['produksi_hilang'], 3) }}</td>
                    <td colspan="2"></td>
                </tr>
            @empty
                <tr><td colspan="14" class="c">Tidak ada pemeliharaan (jam PO / MO) bulan ini.</td></tr>
            @endforelse
            <tr class="total">
                <td colspan="8" class="c">TOTAL</td>
                <td class="n">{{ $n($totals['po']) }}</td>
                <td class="n">{{ $n($totals['moh']) }}</td>
                <td></td>
                <td class="n">{{ $n($totals['produksi_hilang'], 3) }}</td>
                <td colspan="2"></td>
            </tr>
        </tbody>
    </table>
    <div class="note">Sumber: Jam Pembangkit &mdash; jam pemeliharaan (PO) dan Maintenance Outage (MOH). Hari berurutan dihitung satu kali lepas; jam lepas/masuk tampil bila pemeliharaan lebih dari satu hari. Produksi hilang = outage (MW) &times; lama (jam).</div>
</body>
</html>
