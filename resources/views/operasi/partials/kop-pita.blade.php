{{--
    Letterhead of the Operasi Berita Acara and TUG 9 (user, 2026-12-28): the
    ribbon from the left edge of the paper (public/images/laporan/pita-kop.png,
    the user's own picture on white), at the right the PLN Nusantara Power logo
    with UPDK KENDARI and the UL below it.
    Params: $unitName; $kiri: the page's left margin in mm (the ribbon starts at
    the paper's edge); $embed (default true): pictures as data URIs, false where
    the page itself embeds them (Berita Acara text, EmbedsReportLogo).
--}}
@php
    $kopGambar = fn (string $path): string => ($embed ?? true) && is_file(public_path($path))
        ? 'data:image/png;base64,'.base64_encode((string) file_get_contents(public_path($path)))
        : '/'.$path;
@endphp
<table class="kop-pita" style="width: 100%; border-collapse: collapse; margin: -4mm 0 6px;">
    <tr>
        <td style="border: 0; padding: 0; vertical-align: top; text-align: left;">
            <img class="kop-pita-gambar" src="{{ $kopGambar('images/laporan/pita-kop.png') }}" alt="" style="width: 95mm; height: 10mm; margin-left: -{{ $kiri ?? 12 }}mm;">
        </td>
        <td style="border: 0; padding: 0; width: 37mm; vertical-align: top; text-align: left;">
            <img src="{{ $kopGambar('logo/sidebar-logo.png') }}" alt="PLN Nusantara Power" style="width: 37mm; height: 9.5mm;">
            <div style="padding-left: 3.3mm; font-family: Arial, Helvetica, sans-serif; font-size: 6.5pt; font-weight: bold; line-height: 1.15; color: #0070c0; white-space: nowrap;">UPDK KENDARI<br>UL{{ strtoupper(str_replace('-', ' ', $unitName)) }}</div>
        </td>
    </tr>
</table>
