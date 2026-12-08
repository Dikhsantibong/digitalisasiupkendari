@php
    /**
     * One VI. Lampiran sheet of the downloaded Laporan Operasi PDF (landscape):
     * the full daily input sheet behind a compact recap in the body — see
     * OperasiReportTables::lampiran(). Never part of the editor content.
     *
     * @var string $id
     * @var array<string, string> $kop
     * @var string $title
     * @var array{title: string, scope: string, body: string} $part
     */
@endphp
<div class="op-section op-landscape" id="{{ $id }}">
    @include('operasi.laporan.partials.kop', $kop)

    <div class="op-sub-title">{{ $title }}</div>

    @include('operasi.laporan.partials.table-fragment', ['part' => $part])
</div>
