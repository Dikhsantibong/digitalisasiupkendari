@php
    /**
     * One VI. Lampiran sheet of the downloaded Laporan Operasi PDF (landscape):
     * the full daily input sheet behind a compact recap in the body — see
     * OperasiReportTables::lampiran(). Never part of the editor content.
     *
     * One sheet per section (the per-section PDF cache keeps the sheets that
     * did not change); only the first sheet of an input has the id, kop & title.
     *
     * @var string|null $id
     * @var array<string, string>|null $kop
     * @var string|null $title
     * @var array{title: string, scope: string, body: string} $part
 * @var bool|null $portrait  an IK sheet prints portrait (user, 2026-12-11)
     */
@endphp
<div class="op-section{{ ($portrait ?? false) ? '' : ' op-landscape' }}"@if($id) id="{{ $id }}"@endif>
    @if($kop)
        @include('operasi.laporan.partials.kop', $kop)
    @endif

    @if($title)
        <div class="op-sub-title">{{ $title }}</div>
    @endif

    @include('operasi.laporan.partials.table-fragment', ['part' => $part])
</div>
