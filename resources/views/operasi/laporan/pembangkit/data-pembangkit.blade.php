{{--
    DATA - DATA PEMBANGKIT TENAGA LISTRIK (LaporanPembangkitPages::dataPembangkit).
    Params: $unit, $period_label, $rows, $totals.
--}}
@php
    $n = fn (?float $v, int $d = 0): string => $v === null ? '' : number_format($v, $d, ',', '.');
@endphp
<!DOCTYPE html>
<html lang="id">
<head>@include('operasi.laporan.pembangkit.head', ['title' => 'Data Pembangkit - '.$unit->name])</head>
<body>
    @include('operasi.partials.kop-pengusahaan', ['unit' => $unit])
    <div class="title">DATA - DATA PEMBANGKIT TENAGA LISTRIK</div>
    <div class="period">UL PLTD {{ strtoupper($unit->name) }} &bull; DALAM BULAN : {{ $period_label }}</div>
    <table class="grid">
        <thead>
            <tr>
                <th rowspan="3">NO</th>
                <th colspan="5">PUSAT LISTRIK</th>
                <th colspan="5">TRAFO STEP UP</th>
                <th colspan="5">DAYA</th>
            </tr>
            <tr>
                <th rowspan="2">NAMA SENTRAL</th>
                <th colspan="2">MESIN</th>
                <th rowspan="2">TAHUN AWAL OPERASI</th>
                <th rowspan="2">JUMLAH</th>
                <th rowspan="2">MERK</th>
                <th rowspan="2">TEGANGAN HV/LV (KV)</th>
                <th rowspan="2">KAPASITAS (KVA)</th>
                <th rowspan="2">SISTEM</th>
                <th rowspan="2">TEGANGAN</th>
                <th rowspan="2">KAPASITAS TERPASANG MANUFACTURE (KW)</th>
                <th rowspan="2">DAYA MAMPU GROSS (KW)</th>
                <th rowspan="2">DAYA MAMPU NETTO / PASOK (KW)</th>
                <th rowspan="2">STATUS</th>
                <th rowspan="2">EXPIRED SLO</th>
            </tr>
            <tr>
                <th>MERK</th>
                <th>TIPE</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $i => $row)
                <tr>
                    <td class="c">{{ $i + 1 }}</td>
                    <td>{{ $row['name'] }}@if ($row['serial_number'] !== '')<br><span class="ns">Ns. {{ $row['serial_number'] }}</span>@endif</td>
                    <td>{{ $row['merk'] }}</td>
                    <td>{{ $row['type'] }}</td>
                    <td class="c">{{ $row['tahun_operasi'] }}</td>
                    <td class="c">{{ $row['jumlah'] }}</td>
                    <td>{{ $row['trafo_merk'] }}</td>
                    <td class="c">{{ $row['trafo_tegangan'] }}</td>
                    <td class="n">{{ $n($row['trafo_kapasitas_kva']) }}</td>
                    <td class="c">{{ $row['sistem'] }}</td>
                    <td class="c">{{ $row['tegangan_jaringan'] }}</td>
                    <td class="n">{{ $n($row['terpasang']) }}</td>
                    <td class="n">{{ $n($row['gross']) }}</td>
                    <td class="n">{{ $n($row['netto']) }}</td>
                    <td class="c">{{ $row['status'] }}</td>
                    <td class="c">{{ $row['slo_expired_at'] }}</td>
                </tr>
            @empty
                <tr><td colspan="16" class="c">Belum ada mesin aktif.</td></tr>
            @endforelse
            <tr class="total">
                <td colspan="5" class="c">JUMLAH</td>
                <td class="c">{{ $n($totals['jumlah']) }}</td>
                <td colspan="2"></td>
                <td class="n">{{ $n($totals['trafo_kapasitas_kva']) }}</td>
                <td colspan="2"></td>
                <td class="n">{{ $n($totals['terpasang']) }}</td>
                <td class="n">{{ $n($totals['gross']) }}</td>
                <td class="n">{{ $n($totals['netto']) }}</td>
                <td colspan="2"></td>
            </tr>
        </tbody>
    </table>
    <div class="note">Sumber: Master Mesin (Admin &rarr; Mesin); status bulan ini dari Kinerja Unit Mesin / Jam Pembangkit. Status: NO = Normal Operasi, MOH = Maintenance Outage, PO = Planned Outage, MB = Mothballed.</div>
</body>
</html>
