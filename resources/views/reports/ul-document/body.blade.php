@php
    /**
     * Dokumen Laporan UL (Pengusahaan Pembangkit, Logistik, K3L) — one
     * `.ul-section` per page group in Daftar Isi order: I. Sampul, II. Daftar
     * Isi, III. Lembar Pengesahan (portrait; not in the Laporan Pengusahaan
     * Pembangkit, user 2026-12-22), then one landscape section per
     * bagian (KPI akumulasi UL, arah data, perbandingan per unit, grafik 3D,
     * tabel rincian) and the Status Laporan & Kelengkapan Input. The PDF
     * export fills the Daftar Isi page numbers (OrientationPdfMerger::renderSections).
     *
     * @var array<string, mixed> $data  UlReportDocumentBuilder::build()
     */
    $report = $data['report'];
    $ulName = $report['ul']['name'];
    $withPengesahan = ($report['kind'] ?? '') !== 'pengusahaan';
    $roman = $withPengesahan ? ['IV.', 'V.', 'VI.', 'VII.', 'VIII.'] : ['III.', 'IV.', 'V.', 'VI.', 'VII.'];
    $closing = $roman[count($report['parts'])] ?? ($withPengesahan ? 'IX.' : 'VIII.');
@endphp

{{-- ===================== I. SAMPUL (portrait) ===================== --}}
@include('reports.ul-document.cover', ['cover' => \App\Services\Reports\UlReportDocumentBuilder::cover($report)])

{{-- ===================== II. DAFTAR ISI (portrait) ===================== --}}
<div class="ul-section" id="sec-2">
    @include('reports.ul-document.kop', ['ulName' => $ulName, 'title' => 'DAFTAR ISI '.mb_strtoupper($report['title'])])

    <table class="toc-table">
        <tr class="toc-head">
            <td class="n">No.</td>
            <td>Uraian</td>
            <td class="pg">Halaman</td>
        </tr>
        <tr><td class="n">I.</td><td style="font-weight: bold;">SAMPUL</td><td class="pg">&nbsp;</td></tr>
        <tr><td class="n">II.</td><td style="font-weight: bold;">DAFTAR ISI</td><td class="pg"><a href="#sec-2">…</a></td></tr>
        @if ($withPengesahan)
            <tr><td class="n">III.</td><td style="font-weight: bold;">LEMBAR PENGESAHAN</td><td class="pg"><a href="#sec-3">…</a></td></tr>
        @endif
        @foreach ($report['parts'] as $i => $part)
            <tr><td class="n">{{ $roman[$i] }}</td><td style="font-weight: bold;">{{ mb_strtoupper($part['title']) }}</td><td class="pg"><a href="#part-{{ $part['key'] }}">…</a></td></tr>
        @endforeach
        <tr><td class="n">{{ $closing }}</td><td style="font-weight: bold;">STATUS LAPORAN UNIT &amp; KELENGKAPAN INPUT</td><td class="pg"><a href="#sec-status">…</a></td></tr>
    </table>
</div>

{{-- ===================== III. LEMBAR PENGESAHAN (portrait) ===================== --}}
@if ($withPengesahan)
<div class="ul-section" id="sec-3">
    @include('reports.ul-document.kop', ['ulName' => $ulName, 'title' => 'LEMBAR PENGESAHAN'])

    <div class="k3-pengesahan-body">
        <div style="font-weight: bold; margin-bottom: 14px; text-transform: uppercase;">JASA PENDUKUNG TEKNIS 6 SITE - {{ $ulName }}</div>
        <div style="margin-bottom: 14px;">Dengan ini menyatakan bahwa :</div>
        <div style="font-weight: bold; margin-bottom: 16px;">1. {{ mb_strtoupper($report['title']) }} — {{ mb_strtoupper($ulName) }}</div>
        <div style="margin-bottom: 16px; text-align: justify; line-height: 1.6;">Telah disusun berdasarkan data input Laporan Project dan Laporan Divisi seluruh unit pembangkit di bawah {{ $ulName }} ({{ collect($report['units'])->pluck('name')->join(', ') ?: '-' }}) periode {{ $report['period']['label'] }}.</div>
        <div style="margin-bottom: 16px; text-align: justify; line-height: 1.6;">{{ $data['validation'] }} untuk digunakan sebagai dokumen pelaporan dan evaluasi kinerja Unit Layanan.</div>
        <div style="margin-bottom: 22px; text-align: justify; line-height: 1.6;">Demikian lembar pengesahan ini dibuat untuk dapat dipergunakan sebagaimana mestinya.</div>

        <div style="margin-top: 26px; margin-bottom: 16px; text-align: right; padding-right: 15px; font-size: 10.5pt;">{{ $data['tempat_tanggal'] }}</div>

        {!! $data['signatures'] !!}
    </div>
</div>
@endif

{{-- ===================== IV… BAGIAN LAPORAN (landscape) ===================== --}}
@foreach ($report['parts'] as $i => $part)
    <div class="ul-section ul-landscape" id="part-{{ $part['key'] }}">
        @include('reports.ul-document.kop', ['ulName' => $ulName, 'title' => $roman[$i].' '.mb_strtoupper($part['title'])])

        @if ($part['kpis'] !== [])
            <div class="ul-h">A. Indikator Utama (Akumulasi UL)</div>
            <table class="ul-table">
                <tr><th>Indikator</th><th>Bulan Ini (Akumulasi UL)</th><th>Rata-rata per Unit</th><th>Bulan Lalu</th><th>Perubahan</th><th>Penilaian</th></tr>
                @foreach ($part['kpis'] as $kpi)
                    <tr>
                        <td>{{ $kpi['label'] }}</td>
                        <td class="r"><strong>{{ $kpi['value'] }}</strong></td>
                        <td class="r">{{ $kpi['average'] ?? '—' }}</td>
                        <td class="r">{{ $kpi['previous'] }}</td>
                        <td class="c">{{ $kpi['delta'] === null ? '—' : ($kpi['trend'] === 'naik' ? '▲ ' : ($kpi['trend'] === 'turun' ? '▼ ' : '■ ')).number_format(abs($kpi['delta']), 1, ',', '.').'%' }}</td>
                        <td class="c">{{ $kpi['assessment'] ? ucfirst($kpi['assessment']) : '—' }}</td>
                    </tr>
                @endforeach
            </table>
        @else
            <p class="ul-empty">Belum ada unit aktif di bawah UL ini.</p>
        @endif

        @if ($part['insights'] !== [])
            <div class="ul-h">B. Ringkasan Arah Data</div>
            <ul class="ul-insights">
                @foreach ($part['insights'] as $line)
                    <li>{{ $line['text'] }}</li>
                @endforeach
            </ul>
        @endif

        @if ($part['unit_table'] !== null)
            <div class="ul-h">C. {{ $part['unit_table']['title'] }}</div>
            <table class="ul-table">
                <tr>@foreach ($part['unit_table']['columns'] as $column)<th>{{ $column }}</th>@endforeach</tr>
                @foreach ($part['unit_table']['rows'] as $row)
                    <tr>@foreach ($row as $c => $cell)<td class="{{ $c === 0 ? '' : 'r' }}">{{ $cell }}</td>@endforeach</tr>
                @endforeach
                <tr class="ul-foot">@foreach ($part['unit_table']['footer'] as $c => $cell)<td class="{{ $c === 0 ? '' : 'r' }}">{{ $cell }}</td>@endforeach</tr>
            </table>
        @endif

        @if ($part['charts'] !== [])
            <div class="ul-h">D. Grafik 3D &amp; Akumulasi</div>
            <table class="ul-charts">
                @foreach (array_chunk($part['charts'], 2) as $pair)
                    <tr>
                        @foreach ($pair as $chart)
                            <td><div class="ul-chart-title">{{ $chart['title'] }}</div><img src="{{ $chart['image'] }}" alt="{{ $chart['title'] }}"></td>
                        @endforeach
                        @if (count($pair) === 1)<td></td>@endif
                    </tr>
                @endforeach
            </table>
        @endif

        @foreach ($part['sections'] as $s => $section)
            <div class="ul-h">{{ chr(69 + $s) }}. {{ $section['title'] }}</div>
            <table class="ul-table">
                <tr>@foreach ($section['columns'] as $column)<th>{{ $column }}</th>@endforeach</tr>
                @forelse ($section['rows'] as $row)
                    <tr>@foreach ($row as $cell)<td>{{ $cell }}</td>@endforeach</tr>
                @empty
                    <tr><td colspan="{{ count($section['columns']) }}" class="ul-empty">Belum ada data pada periode ini.</td></tr>
                @endforelse
                @if (! empty($section['footer']))
                    <tr class="ul-foot">@foreach ($section['footer'] as $cell)<td>{{ $cell }}</td>@endforeach</tr>
                @endif
            </table>
        @endforeach
    </div>
@endforeach

{{-- ===================== STATUS LAPORAN & KELENGKAPAN (landscape) ===================== --}}
<div class="ul-section ul-landscape" id="sec-status">
    @include('reports.ul-document.kop', ['ulName' => $ulName, 'title' => $closing.' STATUS LAPORAN UNIT & KELENGKAPAN INPUT'])

    @foreach ([$report['reports'], $report['completeness']] as $t => $table)
        <div class="ul-h">{{ chr(65 + $t) }}. {{ $table['title'] }}</div>
        <table class="ul-table">
            <tr>@foreach ($table['columns'] as $column)<th>{{ $column }}</th>@endforeach</tr>
            @forelse ($table['rows'] as $row)
                <tr>@foreach ($row as $c => $cell)<td class="{{ $c === 0 ? '' : 'c' }}">{{ $cell }}</td>@endforeach</tr>
            @empty
                <tr><td colspan="{{ count($table['columns']) }}" class="ul-empty">Tidak ada data.</td></tr>
            @endforelse
        </table>
    @endforeach
</div>
