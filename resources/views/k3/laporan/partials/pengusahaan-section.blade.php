{{--
    One lembar of the Laporan K3 & KAM: an Akses 2 — K3 input / formulir built by
    App\Services\K3\K3PengusahaanReport, also the whole PDF of its own menu
    (k3/pengusahaan/pdf). The kop is the one of the input page (K3Kop): PLN logo,
    organisation lines + title, K3 emblem above the document box. Header & body
    cells: t (text), c (colspan), r (rowspan), w (width), a (l|c|r), b (bold),
    s (section row), i (italic), red (day off), fill (rencana|realisasi|progres
    mark), bad (warning text). Styles: k3/laporan/pengusahaan-sheet-styles.
--}}
@php
    $cellClass = fn (array $cell): string => implode(' ', array_filter([
        match ($cell['a'] ?? null) { 'c' => 'k3p-c', 'r' => 'k3p-r', default => null },
        ! empty($cell['b']) ? 'k3p-b' : null,
        ! empty($cell['s']) ? (! empty($cell['i']) ? 'k3p-group k3p-i' : 'k3p-group') : null,
        ! empty($cell['red']) ? 'k3p-red' : null,
        ! empty($cell['fill']) ? 'k3p-'.$cell['fill'] : null,
        ! empty($cell['bad']) ? 'k3p-bad' : null,
    ]));
    // Helvetica has no ✓ (dompdf printed "?"): symbols outside its set use DejaVu Sans.
    $text = fn (?string $value): string => nl2br((string) preg_replace(
        '/[^\x{0009}-\x{00FF}\x{2013}\x{2014}\x{2018}-\x{201E}\x{2022}\x{2026}\x{20AC}\x{2122}]+/u',
        '<span class="k3p-symbol">$0</span>',
        e(\App\Support\PdfText::normalize($value)),
    ));
    $document = $section['document'] ?? [];
    $aside = $section['aside'] ?? [];
    $days = count($section['head'][1] ?? []) >= 28;
@endphp
@include('k3.laporan.partials.pengusahaan-kop', [
    'title' => $section['title'],
    'subtitle' => 'PERIODE '.preg_replace('/^PERIODE /', '', (string) ($section['period'] ?? 'BULAN '.mb_strtoupper((string) ($period['label'] ?? '')))),
    'unitName' => $unit['name'] ?? '',
    'document' => $document,
    'aside' => $aside,
])

@if (! $section['filled'])
    @include('k3.laporan.partials.no-data', ['message' => $emptyText ?? 'Belum diisi pada periode ini.'])
@else
    @if ($section['source'] !== null)
        <table class="k3p-table k3p-source">
            <tr><td>{!! $text($section['source']) !!}</td></tr>
        </table>
    @endif

    @if ($section['meta'] !== [])
        <table class="k3p-table k3p-meta">
            @foreach (array_chunk($section['meta'], 2, true) as $pair)
                <tr>
                    @foreach ($pair as $label => $value)
                        <td class="k3p-label">{{ $label }}</td>
                        <td @if (count($pair) === 1) colspan="3" @endif>{!! $text($value) !!}</td>
                    @endforeach
                </tr>
            @endforeach
        </table>
    @endif

    <table class="k3p-table{{ $section['orientation'] === 'landscape' ? ' k3p-wide' : '' }}{{ $days ? ' k3p-days' : '' }}">
        <thead>
            @foreach ($section['head'] as $line)
                <tr>
                    @foreach ($line as $cell)
                        <th @if (($cell['c'] ?? 1) > 1) colspan="{{ $cell['c'] }}" @endif
                            @if (($cell['r'] ?? 1) > 1) rowspan="{{ $cell['r'] }}" @endif
                            @if (! empty($cell['red'])) class="k3p-red" @endif
                            @if (! empty($cell['w'])) style="width: {{ $cell['w'] }};" @endif>{{ $cell['t'] }}</th>
                    @endforeach
                </tr>
            @endforeach
        </thead>
        <tbody>
            @forelse ($section['rows'] as $line)
                {{-- Rows joined by a (short) rowspan stay on one page, e.g. RENC / REAL. --}}
                @php
                    $joined = ($joinedRows ?? 0) > 0;
                    $span = (int) collect($line)->max(fn (array $cell): int => $cell['r'] ?? 1);
                    $joinedRows = max(($joinedRows ?? 0) - 1, $span <= 4 ? $span - 1 : 0);
                @endphp
                <tr @if ($joined) style="page-break-before: avoid;" @endif>
                    @foreach ($line as $cell)
                        <td @if (($cell['c'] ?? 1) > 1) colspan="{{ $cell['c'] }}" @endif
                            @if (($cell['r'] ?? 1) > 1) rowspan="{{ $cell['r'] }}" @endif
                            @if ($cellClass($cell) !== '') class="{{ $cellClass($cell) }}" @endif>{!! $text($cell['t']) !!}</td>
                    @endforeach
                </tr>
            @empty
                <tr>
                    <td colspan="{{ max(1, (int) array_sum(array_map(fn (array $c): int => (int) ($c['c'] ?? 1), $section['head'][0] ?? []))) }}" class="k3p-c">Tidak ada data pada periode ini.</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    @if ($section['note'] !== null)
        <table class="k3p-table k3p-note">
            <tr>
                <td class="k3p-label">Catatan</td>
                <td>{!! $text($section['note']) !!}</td>
            </tr>
        </table>
    @endif

    @if (($section['photos'] ?? []) !== [])
        <table class="k3p-table k3p-photos">
            <tr><td colspan="3" class="k3p-group k3p-b">Foto Eviden {{ $section['title'] }}</td></tr>
            @foreach (array_chunk($section['photos'], 3) as $photos)
                <tr>
                    @foreach ($photos as $photo)
                        <td class="k3p-c"><img src="{{ $photo }}" alt="Foto eviden {{ $section['title'] }}"></td>
                    @endforeach
                    @for ($i = count($photos); $i < 3; $i++)
                        <td></td>
                    @endfor
                </tr>
            @endforeach
        </table>
    @endif
@endif
