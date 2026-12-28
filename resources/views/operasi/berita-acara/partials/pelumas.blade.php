@php($fmt = fn ($v) => number_format((float) $v, 2, ',', '.'))
@include('operasi.berita-acara.partials.kop', ['document' => $data['document'], 'unitName' => $data['unit']['name'] ?? ''])
<p class="ba-title">{{ $data['document']['title'] }}</p>
<p style="margin:2px 0;"><strong>NO : {{ $data['document']['number'] }}</strong></p>

<p style="text-align:justify; line-height:1.5;">
    Pada Hari ini <strong>{{ $data['narrative']['hari'] }}</strong>
    Tanggal <strong>{{ $data['narrative']['tanggal_terbilang'] }}</strong>
    Bulan <strong>{{ $data['narrative']['bulan'] }}</strong>
    Tahun <strong>{{ $data['narrative']['tahun_terbilang'] }}</strong>
    ({{ $data['narrative']['tanggal_penuh'] }}) kami yang bertanda tangan di bawah ini
    menyatakan bahwa telah diadakan pemeriksaan fisik pelumas pada
    <strong>{{ $data['unit']['name'] }}</strong> dengan hasil sebagai berikut:
</p>

<table class="ba-data" style="font-size:10px;">
    <thead>
        <tr>
            <th>Jenis Pelumas</th>
            <th>Persediaan Awal</th>
            <th>Penerimaan</th>
            <th>Stock</th>
            <th>Pemakaian Sendiri</th>
            <th>Pengiriman</th>
            <th>Persediaan Administrasi</th>
            <th>Stock Fisik</th>
            <th>Selisih Fisik-Adm</th>
        </tr>
    </thead>
    <tbody>
        @php($t = ['awal' => 0, 'penerimaan' => 0, 'stock' => 0, 'pemakaian' => 0, 'pengiriman' => 0, 'administrasi' => 0, 'fisik' => 0, 'selisih' => 0])
        @forelse ($data['rows'] as $row)
            @php($t['awal'] += $row['awal'])
            @php($t['penerimaan'] += $row['penerimaan'])
            @php($t['stock'] += $row['stock'])
            @php($t['pemakaian'] += $row['pemakaian'])
            @php($t['pengiriman'] += $row['pengiriman'])
            @php($t['administrasi'] += $row['administrasi'])
            @php($t['fisik'] += $row['fisik_liter'])
            @php($t['selisih'] += $row['selisih'])
            <tr>
                <td class="j">{{ $row['jenis'] }}</td>
                <td>{{ $fmt($row['awal']) }}</td>
                <td>{{ $fmt($row['penerimaan']) }}</td>
                <td>{{ $fmt($row['stock']) }}</td>
                <td>{{ $fmt($row['pemakaian']) }}</td>
                <td>{{ $fmt($row['pengiriman']) }}</td>
                <td>{{ $fmt($row['administrasi']) }}</td>
                <td>{{ $fmt($row['fisik_liter']) }}</td>
                <td>{{ $fmt($row['selisih']) }}</td>
            </tr>
        @empty
            <tr><td class="j" colspan="9">Belum ada master pelumas untuk unit ini.</td></tr>
        @endforelse
        <tr class="total">
            <td class="j">JUMLAH TOTAL</td>
            <td>{{ $fmt($t['awal']) }}</td>
            <td>{{ $fmt($t['penerimaan']) }}</td>
            <td>{{ $fmt($t['stock']) }}</td>
            <td>{{ $fmt($t['pemakaian']) }}</td>
            <td>{{ $fmt($t['pengiriman']) }}</td>
            <td>{{ $fmt($t['administrasi']) }}</td>
            <td>{{ $fmt($t['fisik']) }}</td>
            <td>{{ $fmt($t['selisih']) }}</td>
        </tr>
    </tbody>
</table>

<p class="ba-note">Demikian Berita Acara ini dibuat untuk digunakan sebagaimana mestinya.</p>
<p class="ba-note">Catatan: * Selisih disebabkan karena: {{ !empty($data['catatan']) ? $data['catatan'] : '..................................................' }}</p>

@include('operasi.berita-acara.partials.signatures', ['data' => $data])
