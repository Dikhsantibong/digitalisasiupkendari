{{-- Kop of the Pemeliharaan sheets FMKD-314-10.3.x, as on their page. Params: $logoLeft, $logoK3, $title, $bar (title colour), $document, $unitLabel. --}}
<table class="kop">
    <tr>
        <td style="width: 18%;">@if ($logoLeft)<img src="{{ $logoLeft }}" alt="PLN Nusantara Power" style="height: 30px;">@endif</td>
        <td class="center" style="font-size: 11px; font-weight: bold;">PT. PLN NUSANTARA POWER<br>UNIT PEMBANGKITAN KENDARI</td>
        <td style="width: 22%; text-align: right;">@if ($logoK3)<img src="{{ $logoK3 }}" alt="K3" style="height: 30px;">@endif</td>
    </tr>
    <tr>
        <td colspan="2" class="center" style="font-size: 11px; font-weight: bold; padding: 8px;{{ ! empty($bar) ? ' background-color: '.$bar.';' : '' }}">{{ $title }}</td>
        <td style="font-size: 7.5px; line-height: 1.5;">No. Dokumen : {{ $document['number'] }}<br>No. Revisi : {{ $document['revision'] }}<br>Tanggal : {{ $document['date'] }}</td>
    </tr>
    <tr>
        <td colspan="3" style="font-size: 9px; font-weight: bold;">{{ $unitLabel }}</td>
    </tr>
</table>
