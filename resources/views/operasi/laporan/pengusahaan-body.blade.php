@php
    /**
     * Laporan Operasi: sampul, daftar isi (no Lembar Pengesahan — user
     * 2026-12-22; the approvals stay in the report workflow), then every chapter of OperasiPengusahaanBook in the
     * order of the unit's Daftar Isi (user 2026-12-28: kop, "HAL." on the right, SAMPUL I and DAFTAR ISI II, page 1 =
     * the first chapter). Each part is one `.op-p-section` block (with
     * `.op-p-landscape` when it prints landscape); the PDF export renders them
     * in order and merges the portrait and landscape pages
     * (OrientationPdfMerger::renderSections), filling the Daftar Isi page numbers.
     *
     * @var array<string, mixed> $data  App\Services\Operasi\OperasiPengusahaanDocument::build()
     */
    $report = $data['report'] ?? [];
    $unit = $report['unit'] ?? [];
    $period = $report['period'] ?? [];
    $signatories = $report['signatories'] ?? [];
    $number = $data['document']['number'] ?? '';
    /** @var list<array{no: int, key: string, title: string, parts: list<array{id: string, orientation: string, scope: string, body: string, css: string}>}> $chapters */
    $chapters = $data['chapters'] ?? [];
@endphp

<div class="op-p-section" id="bab-sampul">
    @include('reports.partials.pengusahaan-cover', [
        'title' => 'LAPORAN OPERASI',
        'subtitle' => 'BIDANG OPERASI',
        'unitName' => $unit['name'] ?? '',
        'monthName' => $period['month_name'] ?? '',
        'year' => $period['year'] ?? '',
    ])
</div>

<div class="page-break"></div>

<div class="op-p-section" id="bab-daftar-isi">
    @include('operasi.partials.kop-pengusahaan', ['unit' => (object) ['name' => $unit['name'] ?? ''], 'kopLogo' => '/logo/sidebar-logo.png'])
    <div class="op-p-toc-title">DAFTAR ISI</div>
    <table class="op-p-toc">
        <tr class="head"><td></td><td class="pg">HAL.</td></tr>
        <tr><td>SAMPUL</td><td class="pg">I</td></tr>
        <tr><td>DAFTAR ISI</td><td class="pg">II</td></tr>
        @foreach ($chapters as $chapter)
            <tr>
                <td>{{ $chapter['title'] }}</td>
                <td class="pg"><a href="#{{ $chapter['parts'][0]['id'] }}">…</a></td>
            </tr>
        @endforeach
    </table>
</div>

@foreach ($chapters as $chapter)
    @foreach ($chapter['parts'] as $part)
        <div class="page-break"></div>
        <div class="op-p-section{{ $part['orientation'] === 'landscape' ? ' op-p-landscape' : '' }}" id="{{ $part['id'] }}">
            <div class="{{ $part['scope'] }}">{!! $part['body'] !!}</div>
        </div>
    @endforeach
@endforeach
