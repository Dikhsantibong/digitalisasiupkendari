{{--
    The kop of the front pages: PLN logo, the organisation lines, MKP logo.

    @var list<string> $lines
--}}
<table class="k3-official-kop">
    @foreach ($lines as $line)
        <tr>
            @if ($loop->first)
                <td rowspan="{{ count($lines) }}" class="kop-logo-left">
                    <img src="/logo/sidebar-logo.png" alt="PLN Nusantara Power" style="max-height: 42px; max-width: 120px;">
                </td>
            @endif
            <td style="font-size: 9pt;" class="kop-center-cell {{ $loop->last ? 'kop-section-title' : '' }}">{{ mb_strtoupper($line) }}</td>
            @if ($loop->first)
                <td rowspan="{{ count($lines) }}" class="kop-logo-right pdm-kop-logo-right">
                    <img src="/logo/mkp.jpg" alt="Mitra Karya Prima">
                </td>
            @endif
        </tr>
    @endforeach
</table>
