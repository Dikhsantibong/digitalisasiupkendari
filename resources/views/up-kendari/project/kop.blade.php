{{-- The kop of the Input Project sheets, as on the formulir of UP Kendari. --}}
<table class="kop">
    <tr>
        <td class="logo"><img src="{{ $logoLeft }}" alt="PLN Nusantara Power" style="height:32px;"></td>
        <td class="judul">
            @foreach ($heading as $line)
                <div>{{ $line }}</div>
            @endforeach
        </td>
        <td class="logo" style="text-align:right;"><img src="{{ $logoRight }}" alt="Mitra Karya Prima" style="height:36px;"></td>
    </tr>
</table>
