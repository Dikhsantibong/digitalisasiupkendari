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
    menyatakan bahwa telah diadakan pemeriksaan Bahan Bakar Minyak
    <strong>{{ $data['fuel_label'] }}</strong> pada <strong>{{ $data['unit']['name'] }}</strong>
    dengan hasil sebagai berikut:
</p>

<table class="ba-rows">
    <tr><td class="label">1. Persediaan Awal</td><td class="val">{{ $fmt($data['persediaan_awal']) }} Liter</td></tr>
    <tr><td class="label">2. Penerimaan BBM ({{ $data['fuel_label'] }})</td><td class="val"></td></tr>
    <tr><td class="label indent">{{ $data['penerimaan_range'] }} pukul 10.00</td><td class="val">{{ $fmt($data['penerimaan_total']) }} Liter</td></tr>
    <tr class="sub"><td class="label">A. Jumlah Stock BBM {{ $data['fuel_label'] }}</td><td class="val">{{ $fmt($data['jumlah_stock']) }} Liter</td></tr>

    <tr><td class="label">3. Pemakaian Mesin PLN</td><td class="val"></td></tr>
    @forelse ($data['pemakaian'] as $item)
        <tr><td class="label indent">{{ $item['mesin'] }}</td><td class="val">{{ $fmt($item['liter']) }} Liter</td></tr>
    @empty
        <tr><td class="label indent">—</td><td class="val">0,00 Liter</td></tr>
    @endforelse
    <tr class="sub"><td class="label">B. Jumlah Pemakaian (3)</td><td class="val">{{ $fmt($data['pemakaian_total']) }} Liter</td></tr>
    <tr class="sub"><td class="label">C. Jumlah Pengiriman</td><td class="val">{{ $fmt($data['pengiriman']) }} Liter</td></tr>
    <tr class="sub"><td class="label">D. Persediaan menurut Administrasi (A-B-C)</td><td class="val">{{ $fmt($data['administrasi']) }} Liter</td></tr>

    <tr><td class="label">Jumlah Persediaan menurut Fisik:</td><td class="val"></td></tr>
    @forelse ($data['fisik'] as $item)
        <tr><td class="label indent">{{ $item['tangki'] }}</td><td class="val">{{ $fmt($item['liter']) }} Liter</td></tr>
    @empty
        <tr><td class="label indent">—</td><td class="val">0,00 Liter</td></tr>
    @endforelse
    <tr class="sub"><td class="label">E. Jumlah Persediaan menurut Fisik</td><td class="val">{{ $fmt($data['fisik_total']) }} Liter</td></tr>
    <tr class="sub"><td class="label">F. Selisih Administrasi vs Fisik (E-D)</td><td class="val">{{ $fmt($data['selisih']) }} Liter</td></tr>
</table>

<p class="ba-note">Catatan: * Selisih disebabkan karena: {{ !empty($data['catatan']) ? $data['catatan'] : '..................................................' }}</p>

@include('operasi.berita-acara.partials.signatures', ['data' => $data])
