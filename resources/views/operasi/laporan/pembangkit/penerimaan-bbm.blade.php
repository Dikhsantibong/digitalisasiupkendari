{{--
    REKAP PENERIMAAN BAHAN BAKAR MINYAK (LaporanPembangkitPages::penerimaanBbm):
    every day of the month. Params: $unit, $period_label, $fuels, $days, $totals.
--}}
@php
    $n = fn (?float $v, int $d = 2): string => $v === null || $v == 0 ? '-' : number_format($v, $d, ',', '.');
@endphp
<!DOCTYPE html>
<html lang="id">
<head>@include('operasi.laporan.pembangkit.head', ['title' => 'Rekap Penerimaan BBM - '.$unit->name, 'fontSize' => 6.6])</head>
<body>
    @include('operasi.partials.kop-pengusahaan', ['unit' => $unit])
    <div class="title">REKAP PENERIMAAN BAHAN BAKAR MINYAK</div>
    <div class="period">{{ strtoupper($unit->name) }} &bull; {{ $period_label }}</div>
    <table class="grid">
        <thead>
            <tr>
                <th rowspan="2">NO</th>
                <th rowspan="2">TANGGAL</th>
                <th rowspan="2">TERIMA DARI / PEMASOK</th>
                <th colspan="{{ 9 + count($fuels) - 1 }}">SURAT PENGANTAR / FAKTUR DAN JENIS BAHAN BAKAR</th>
                <th rowspan="2">KETERANGAN</th>
            </tr>
            <tr>
                <th>NOMOR SURAT</th>
                <th>TANGGAL UNLOADING</th>
                @foreach ($fuels as $fuel)
                    <th>{{ $fuel }} (L)</th>
                @endforeach
                <th>NILAI KALOR (KCAL/L)</th>
                <th>DIKIRIM DENGAN</th>
                <th>HARGA BAHAN BAKAR/L (RP)</th>
                <th>ONGKOS ANGKUT/L (RP)</th>
                <th>BIAYA SURVEYOR/L (RP)</th>
                <th>TOTAL HARGA (RP)</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($days as $i => $day)
                <tr>
                    <td class="c">{{ $i + 1 }}</td>
                    <td class="c">{{ $day['date']->format('d-m-Y') }}</td>
                    <td class="c">{{ $day['pemasok'] }}</td>
                    <td class="c">{{ $day['nomor_surat'] }}</td>
                    <td class="c">{{ $day['date']->format('d-m-Y') }}</td>
                    @foreach ($fuels as $fuel)
                        <td class="n">{{ $n($day['volumes'][$fuel]) }}</td>
                    @endforeach
                    <td class="n">{{ $n($day['nilai_kalor']) }}</td>
                    <td class="c">{{ $day['dikirim'] }}</td>
                    <td class="n">{{ $n($day['harga_per_liter']) }}</td>
                    <td class="n">{{ $n($day['ongkos_angkut']) }}</td>
                    <td class="n">{{ $n($day['biaya_surveyor']) }}</td>
                    <td class="n">{{ $n($day['total_harga']) }}</td>
                    <td>{{ $day['keterangan'] }}</td>
                </tr>
            @endforeach
            <tr class="total">
                <td colspan="5" class="c">JUMLAH</td>
                @foreach ($fuels as $fuel)
                    <td class="n">{{ $n($totals['volumes'][$fuel]) }}</td>
                @endforeach
                <td colspan="5"></td>
                <td class="n">{{ $n($totals['total_harga']) }}</td>
                <td></td>
            </tr>
        </tbody>
    </table>
    <div class="note">Sumber: Rekap Penerimaan BBM (Input Laporan Operasi) &mdash; penerimaan Fuel Facility beserta koreksinya. Total harga = liter &times; (harga + ongkos angkut + biaya surveyor) per liter.</div>
</body>
</html>
