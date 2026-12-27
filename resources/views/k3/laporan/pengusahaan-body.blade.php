@php
    /**
     * Laporan K3 & KAM: sampul, daftar isi (with the filling status of every
     * form), then one lembar per Akses 2 — K3 input & formulir in the order of
     * the menu (no Lembar Pengesahan; the approvals stay in the report
     * workflow). Each part is one `.k3-p-section` block, with `.k3-p-landscape`
     * when it prints landscape; the PDF export renders them in order and fills
     * in the Daftar Isi page numbers (OrientationPdfMerger::renderSections).
     *
     * @var array<string, mixed> $data  App\Services\K3\K3DocumentBuilder::buildPengusahaan()
     */
    $report = $data['report'] ?? [];
    $unit = $report['unit'] ?? [];
    $period = $report['period'] ?? [];
    /** @var list<array<string, mixed>> $sections  App\Services\K3\K3PengusahaanReport::sections() */
    $sections = $data['pengusahaan'] ?? [];
@endphp

<div class="k3-p-section" id="bab-sampul">
    @include('reports.partials.pengusahaan-cover', [
        'title' => 'LAPORAN KINERJA K3 & KAM',
        'subtitle' => 'LAPORAN K3 & KAM',
        'unitName' => $unit['name'] ?? '',
        'monthName' => $period['month_name'] ?? '',
        'year' => $period['year'] ?? '',
    ])
</div>

<div class="page-break"></div>

<div class="k3-p-section" id="bab-daftar-isi">
    @include('k3.laporan.partials.pengusahaan-kop', [
        'title' => 'Daftar Isi',
        'subtitle' => 'LAPORAN KINERJA K3 & KAM — PERIODE BULAN '.mb_strtoupper((string) ($period['label'] ?? '')),
        'unitName' => $unit['name'] ?? '',
        'document' => ['No. Dokumen' => $data['document']['number'] ?? '-'],
    ])
    <table class="k3p-table k3p-toc">
        <thead>
            <tr><th style="width: 8%;">No</th><th>Uraian</th><th style="width: 18%;">Status</th><th style="width: 14%;">Halaman</th></tr>
        </thead>
        <tbody>
            @foreach ($sections as $section)
                <tr>
                    <td class="k3p-c">{{ $section['no'] }}</td>
                    <td>{{ $section['title'] }}</td>
                    <td class="k3p-c{{ $section['filled'] ? '' : ' k3p-bad' }}">{{ $section['filled'] ? 'Terisi' : 'Belum diisi' }}</td>
                    <td class="k3p-c"><a href="#bab-{{ $section['key'] }}">…</a></td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>

@foreach ($sections as $section)
    <div class="page-break"></div>
    <div class="k3-p-section{{ $section['orientation'] === 'landscape' ? ' k3-p-landscape' : '' }}" id="bab-{{ $section['key'] }}">
        @include('k3.laporan.partials.pengusahaan-section', ['section' => $section, 'unit' => $unit, 'period' => $period])
    </div>
@endforeach
