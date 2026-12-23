@php
    /**
     * Laporan CBM, PDM & Maturity Level UPDK Kendari (user, 2026-12-24): Sampul,
     * Daftar Isi with the Lampiran as its last chapter, Resume Statistik, then
     * one `.pdm-section` per item of the Daftar Isi (LaporanBuilder). A section
     * that also carries `.pdm-landscape` prints on landscape paper; the PDF
     * export fills in the page numbers (OrientationPdfMerger::renderSections).
     *
     * @var array<string, mixed> $data
     */
    $period = $data['report']['period']['label'];
    $team = $data['report']['team'];
    $resume = $data['report']['resume'];
    $charts = $data['report']['resume_charts'];
    $outline = $data['outline'];
    // A chapter starts where its first item does.
    $anchor = fn (int $index): string => collect($outline)->slice($index)->first(fn (array $item): bool => $item['key'] !== null)['key'];
@endphp

{{-- ===================== SAMPUL (portrait) ===================== --}}
<div class="pdm-section" id="sec-1">
    <div class="k3-cover">
        <svg class="k3-cover-bg" viewBox="0 0 794 1123" xmlns="http://www.w3.org/2000/svg">
            <polygon points="0,0 210,0 0,270" fill="#0b2545" />
            <polygon points="210,0 248,0 0,320 0,270" fill="#00a3e0" />
            <polygon points="248,0 262,0 0,338 0,320" fill="#f59e0b" />
            <polygon points="0,110 135,35 110,170 0,230" fill="#0080b0" opacity="0.25" />
            <polygon points="460,1123 794,520 794,1123" fill="#005b82" />
            <path d="M 0 715 Q 220 815 540 735 Q 568 725 565 750 C 560 780 480 960 470 1123 L 0 1123 Z" fill="#0b2545" />
            <path d="M 0 707 Q 220 807 540 727 Q 575 717 572 750 C 567 780 487 960 477 1123 L 470 1123 C 480 960 560 780 565 750 Q 568 725 540 735 Q 220 815 0 715 Z" fill="#f59e0b" />
        </svg>

        <div class="k3-cover-content">
            <div class="k3-cover-logos"><img src="/logo/sidebar-logo.png" class="k3-logo-pln" alt="PLN Nusantara Power"></div>

            <div class="k3-cover-title-wrap">
                <h1 class="k3-cover-main-title">LAPORAN CBM, PDM &amp;<br>MATURITY LEVEL<br>UPDK KENDARI</h1>
                <div class="k3-cover-title-line"></div>
                <div class="upk-cover-period">{{ mb_strtoupper($period) }}</div>
            </div>

            @if ($team !== [])
                <div class="upk-cover-team">
                    <div class="judul">Team Maturity Level :</div>
                    <table>
                        @foreach ($team as $name)
                            <tr><td class="no">{{ $loop->iteration }}.</td><td>{{ $name }}</td></tr>
                        @endforeach
                    </table>
                </div>
            @endif
        </div>
    </div>
</div>

{{-- ===================== DAFTAR ISI (portrait) ===================== --}}
<div class="pdm-section" id="sec-2">
    @include('up-kendari.laporan.partials.kop', ['title' => 'DAFTAR ISI', 'periodLabel' => $period])

    <table class="toc-table upk-toc">
        <tr class="toc-head">
            <td class="n">No.</td>
            <td>Uraian</td>
            <td class="pg">Halaman</td>
        </tr>
        <tr class="pdm-toc-group"><td class="n"></td><td>DAFTAR ISI</td><td class="pg"><a href="#sec-2">…</a></td></tr>
        <tr class="pdm-toc-group"><td class="n"></td><td>RESUME STATISTIK</td><td class="pg"><a href="#sec-3">…</a></td></tr>
        @foreach ($outline as $index => $item)
            <tr @class(['pdm-toc-group' => $item['level'] === 0])>
                <td class="n">{{ $item['no'] }}</td>
                <td class="upk-toc-{{ $item['level'] }}">{{ $item['title'] }}</td>
                <td class="pg"><a href="#part-{{ $anchor($index) }}">…</a></td>
            </tr>
        @endforeach
    </table>
</div>

{{-- ===================== RESUME STATISTIK (landscape) ===================== --}}
<div class="pdm-section pdm-landscape" id="sec-3">
    @include('up-kendari.laporan.partials.kop', ['title' => 'RESUME STATISTIK', 'periodLabel' => $period])

    <div class="k3-resume-note">{{ $resume['kesimpulan'] }}</div>

    <table class="k3-resume-charts">
        <tr>
            @foreach (['gauge' => ['Grafik lingkaran rata-rata capaian jadwal', 32.6], 'capaian' => ['Grafik batang capaian setiap jadwal visit', 67.4]] as $chart => [$alt, $width])
                <td style="width: {{ $width }}%;">
                    @if ($charts[$chart])
                        <img src="{{ $charts[$chart] }}" alt="{{ $alt }}">
                    @else
                        <div class="k3-resume-empty">{{ $alt }}: belum ada rencana pada semester ini.</div>
                    @endif
                </td>
            @endforeach
        </tr>
    </table>
    <table class="k3-resume-charts">
        <tr>
            @foreach (['kunjungan' => 'Grafik kolom kunjungan per bulan', 'komposisi' => 'Grafik donut komposisi pengukuran'] as $chart => $alt)
                <td style="width: 50%;">
                    @if ($charts[$chart])
                        <img src="{{ $charts[$chart] }}" alt="{{ $alt }}">
                    @else
                        <div class="k3-resume-empty">{{ $alt }}: belum ada data pada semester ini.</div>
                    @endif
                </td>
            @endforeach
        </tr>
    </table>

    <table class="k3-resume-bottom">
        <tr>
            <td style="width: 64%;">
                <table class="k3-resume-table">
                    <thead>
                        <tr>
                            <th style="width: 4%;">NO</th>
                            <th style="width: 31%;">DESKRIPSI</th>
                            <th style="width: 9%;">RENCANA</th>
                            <th style="width: 10%;">REALISASI</th>
                            <th style="width: 11%;">SATUAN</th>
                            <th style="width: 10%;">CAPAIAN</th>
                            <th style="width: 25%;">KETERANGAN</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($resume['groups'] as $group)
                            <tr class="group-row">
                                <td class="c">{{ $group['roman'] }}</td>
                                <td colspan="6">{{ $group['title'] }}</td>
                            </tr>
                            @foreach ($group['rows'] as $row)
                                <tr>
                                    <td class="c">{{ $row['no'] }}</td>
                                    <td>{{ $row['deskripsi'] }}</td>
                                    <td class="c">{{ $row['target'] ?? '-' }}</td>
                                    <td class="c">{{ $row['realisasi'] }}</td>
                                    <td class="c">{{ $row['satuan'] }}</td>
                                    <td class="c">{{ $row['analisa'] }}</td>
                                    <td>{{ $row['keterangan'] }}</td>
                                </tr>
                            @endforeach
                        @endforeach
                        <tr class="group-row">
                            <td colspan="5">RATA-RATA CAPAIAN JADWAL (maksimal 100% per baris)</td>
                            <td class="c">{{ $resume['average'] }}</td>
                            <td>{{ $resume['filled'] }} dari {{ $resume['total'] }} data terisi</td>
                        </tr>
                    </tbody>
                </table>
            </td>
            <td class="k3-resume-side">
                @foreach (['bulanan' => 'Grafik kolom pengukuran per bulan', 'cakupan' => 'Grafik kolom pembangkit terukur per formulir'] as $chart => $alt)
                    @if ($charts[$chart])
                        <img src="{{ $charts[$chart] }}" alt="{{ $alt }}">
                    @else
                        <div class="k3-resume-empty">{{ $alt }}: belum ada data pada semester ini.</div>
                    @endif
                @endforeach
            </td>
        </tr>
    </table>
</div>

{{-- ===================== ISI & LAMPIRAN (one section per item) ===================== --}}
@foreach ($data['parts'] as $part)
    <div class="pdm-section {{ $part['orientation'] === 'landscape' ? 'pdm-landscape' : '' }}" id="part-{{ $part['key'] }}">
        <div class="upk-section-title">{{ $part['no'] }} {{ $part['title'] }}</div>
        @if ($part['body'] === null)
            @include('k3.laporan.partials.no-data', ['message' => $part['empty']])
        @else
            <div class="{{ $part['scope'] }}">
                {!! $part['body'] !!}
            </div>
        @endif
    </div>
@endforeach
