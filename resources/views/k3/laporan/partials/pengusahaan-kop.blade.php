{{--
    The kop of an Akses 2 — K3 lembar, the printed twin of K3Kop
    (resources/js/components/pengusahaan/k3-kop.tsx).
    Params: $title, $subtitle (line under it), $unitName, optional $document
    (label => value lines below the K3 emblem) and $aside (lines instead of a
    document box, e.g. the Keputusan Direksi of the kecelakaan forms).
--}}
@php
    $document ??= [];
    $aside ??= [];
    $unitLine = mb_strtoupper((string) preg_replace('/^UL(?=\s|PLTD)\s*/i', '', trim((string) $unitName)));
    $unitLine = str_starts_with($unitLine, 'PLTD')
        ? 'PUSAT LISTRIK TENAGA DIESEL '.trim(substr($unitLine, 4))
        : $unitLine;
    $lines = max(1, count($document));
@endphp
<table class="k3p-kop">
    <tr>
        <td class="k3p-kop-logo" rowspan="{{ 3 + $lines }}"><img src="/logo/sidebar-logo.png" alt="PLN Nusantara Power"></td>
        <td class="k3p-kop-org">PT. PLN NUSANTARA POWER</td>
        <td class="k3p-kop-emblem" rowspan="{{ $document === [] && $aside === [] ? 4 : 3 }}" @if ($document !== []) colspan="2" @endif><img src="/logo/k3.png" alt="Logo K3"></td>
    </tr>
    <tr>
        <td class="k3p-kop-org">UNIT PEMBANGKITAN KENDARI</td>
    </tr>
    <tr>
        <td class="k3p-kop-org">UNIT LAYANAN {{ $unitLine }}</td>
    </tr>
    @if ($document === [])
        <tr>
            <td class="k3p-kop-center">
                <div class="k3p-kop-title">{{ mb_strtoupper($title) }}</div>
                <div class="k3p-kop-period">{{ $subtitle }}</div>
            </td>
            @if ($aside !== [])
                <td class="k3p-kop-aside">
                    @foreach ($aside as $line)
                        <div>{{ $line }}</div>
                    @endforeach
                </td>
            @endif
        </tr>
    @endif
    @foreach ($document as $label => $value)
        <tr>
            @if ($loop->first)
                <td class="k3p-kop-center" rowspan="{{ $lines }}">
                    <div class="k3p-kop-title">{{ mb_strtoupper($title) }}</div>
                    <div class="k3p-kop-period">{{ $subtitle }}</div>
                </td>
            @endif
            <td class="k3p-kop-label">{{ $label }}</td>
            <td class="k3p-kop-value">{{ $value }}</td>
        </tr>
    @endforeach
</table>
